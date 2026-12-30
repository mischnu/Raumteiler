<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\BookingRequest;
use App\Models\Club;
use App\Models\Room;
use App\Models\User;
use App\Notifications\BookingAwaitingApprovalNotification;
use App\Notifications\GuestRequestAnsweredNotification;
use App\Notifications\GuestRequestForApproversNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Gast-Anfragen landen direkt als „externe“ Vormerkung bei den Genehmigern.
 * Sie blockieren keine Zeiträume – Mitglieder haben Vorrang.
 */
class ExternalRequestTest extends TestCase
{
    use RefreshDatabase;

    private Club $tsv;

    private Club $chor;

    private User $admin;

    private User $approverTsv;

    private User $approverChor;

    private User $member;

    private Room $tsvRoom;

    private Room $shared;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();

        $this->tsv = Club::query()->create(['name' => 'TSV', 'color' => '#0ea5e9']);
        $this->chor = Club::query()->create(['name' => 'Chor', 'color' => '#e11d48']);
        $this->admin = $this->user('admin');
        $this->approverTsv = $this->user('approver', $this->tsv);
        $this->approverChor = $this->user('approver', $this->chor);
        $this->member = $this->user('member', $this->tsv);
        $this->tsvRoom = Room::query()->create(['name' => 'Clubraum', 'color' => '#000000', 'club_id' => $this->tsv->id, 'price_per_hour' => 20]);
        $this->shared = Room::query()->create(['name' => 'Saal', 'color' => '#000000', 'price_per_hour' => 30]);
    }

    private function user(string $role, ?Club $club = null): User
    {
        $u = User::factory()->create();
        $u->forceFill(['role' => $role, 'club_id' => $club?->id])->save();

        return $u->fresh();
    }

    private function guestRequest(array $rooms = [], bool $wholeHouse = false, string $time = '14:00', string $end = '18:00'): Booking
    {
        $day = now()->addWeeks(2)->toDateString();
        $this->post(route('public.request.store'), [
            'name' => 'Gerda Gast', 'email' => 'gerda@example.org', 'purpose' => 'Hochzeit', 'organization' => 'Familie Gast',
            'room_ids' => array_map(fn (Room $r) => $r->id, $rooms), 'is_whole_house' => $wholeHouse,
            'start_date' => $day, 'start_time' => $time, 'end_date' => $day, 'end_time' => $end,
            'privacy' => true, 'website' => '', 'form_token' => Crypt::encryptString((string) (time() - 30)),
        ])->assertRedirect(route('public.request.thanks'));

        return Booking::query()->whereNotNull('booking_request_id')->latest('id')->firstOrFail();
    }

    public function test_guest_request_becomes_external_pending_booking(): void
    {
        $booking = $this->guestRequest([$this->tsvRoom]);

        $this->assertSame('pending', $booking->status);
        $this->assertTrue($booking->isExternal());
        $this->assertNull($booking->created_by);
        $this->assertSame('Hochzeit (Familie Gast)', $booking->title);
        $this->assertSame('gerda@example.org', $booking->contact_email);
        $this->assertEquals(80, (float) $booking->price); // 4 Std. × 20 €
        $this->assertSame('pending', $booking->status);

        // Nur die Genehmiger des betroffenen Vereins, und nur die Anfrage-Mail (keine doppelte Freigabe-Mail)
        Notification::assertSentTo($this->approverTsv, GuestRequestForApproversNotification::class);
        Notification::assertNotSentTo($this->approverChor, GuestRequestForApproversNotification::class);
        Notification::assertNotSentTo($this->approverTsv, BookingAwaitingApprovalNotification::class);
    }

    public function test_members_are_not_involved(): void
    {
        $booking = $this->guestRequest([$this->tsvRoom]);

        $this->actingAs($this->member)->post(route('approvals.approve', $booking))->assertForbidden();
        $this->actingAs($this->member)->get('/anfragen')->assertNotFound();
        Notification::assertNotSentTo($this->member, GuestRequestForApproversNotification::class);
    }

    public function test_approval_with_message_and_price_confirms_and_informs_guest(): void
    {
        $booking = $this->guestRequest([$this->shared]);

        $this->actingAs($this->approverTsv)->post(route('approvals.approve', $booking), ['guest_message' => 'Schlüssel gibt es bei Siggi.', 'price' => 99])->assertRedirect();
        $this->assertSame('pending', $booking->fresh()->status);
        Notification::assertSentOnDemandTimes(GuestRequestAnsweredNotification::class, 0);

        $this->actingAs($this->approverChor)->post(route('approvals.approve', $booking))->assertRedirect();

        $fresh = $booking->fresh();
        $this->assertSame('confirmed', $fresh->status);
        $this->assertEquals(99, (float) $fresh->price);
        $this->assertSame('Schlüssel gibt es bei Siggi.', BookingRequest::query()->sole()->response_message);
        Notification::assertSentOnDemand(GuestRequestAnsweredNotification::class, fn ($n) => $n->accepted && $n->message === 'Schlüssel gibt es bei Siggi.');
    }

    public function test_rejection_declines_request_and_informs_guest(): void
    {
        $booking = $this->guestRequest([$this->shared]);

        $this->actingAs($this->approverChor)->post(route('approvals.reject', $booking), ['reason' => 'Da ist Chorprobe.'])->assertRedirect();

        $this->assertSame('rejected', $booking->fresh()->status);
        Notification::assertSentOnDemand(GuestRequestAnsweredNotification::class, fn ($n) => ! $n->accepted && $n->message === 'Da ist Chorprobe.');
    }

    public function test_external_requests_do_not_block_members(): void
    {
        $this->guestRequest([$this->tsvRoom]);
        $day = now()->addWeeks(2)->toDateString();

        $this->actingAs($this->member)->post(route('bookings.store'), [
            'title' => 'Training', 'room_ids' => [$this->tsvRoom->id],
            'start_date' => $day, 'start_time' => '15:00', 'end_date' => $day, 'end_time' => '17:00',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, Booking::query()->count());
    }

    public function test_external_request_conflicting_with_member_booking_can_only_be_rejected(): void
    {
        $external = $this->guestRequest([$this->tsvRoom]);
        $day = now()->addWeeks(2)->toDateString();
        $this->actingAs($this->approverTsv)->post(route('bookings.store'), [
            'title' => 'Vereinsabend', 'room_ids' => [$this->tsvRoom->id],
            'start_date' => $day, 'start_time' => '16:00', 'end_date' => $day, 'end_time' => '20:00',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->approverTsv)->post(route('approvals.approve', $external))->assertSessionHasErrors('approve');
        $this->assertSame('pending', $external->fresh()->status);

        $this->actingAs($this->approverTsv)->post(route('approvals.reject', $external))->assertRedirect();
        $this->assertSame('rejected', $external->fresh()->status);
    }

    public function test_pending_external_requests_are_hidden_publicly_and_from_members(): void
    {
        $this->guestRequest([$this->tsvRoom]);
        $range = ['start' => now()->toIso8601String(), 'end' => now()->addWeeks(3)->toIso8601String()];

        $this->getJson(route('public.events', $range))->assertJsonCount(0);
        $this->actingAs($this->member)->getJson(route('calendar.events', $range))->assertJsonCount(0);
        $this->actingAs($this->approverTsv)->getJson(route('calendar.events', $range))
            ->assertJsonCount(1)
            ->assertJsonPath('0.external', true)
            ->assertJsonPath('0.guest.name', 'Gerda Gast');
    }

    public function test_approvals_page_marks_external_requests(): void
    {
        $this->guestRequest([$this->tsvRoom]);
        $day = now()->addWeeks(3)->toDateString();
        $this->actingAs($this->member)->post(route('bookings.store'), [
            'title' => 'Mitgliedertermin', 'room_ids' => [$this->tsvRoom->id],
            'start_date' => $day, 'start_time' => '10:00', 'end_date' => $day, 'end_time' => '12:00',
        ]);

        $this->actingAs($this->approverTsv)->get(route('approvals.index'))
            ->assertInertia(fn ($page) => $page->has('groups', 2)
                ->where('groups.0.external', false)
                ->where('groups.1.external', true)
                ->where('groups.1.booking.guest.email', 'gerda@example.org'));
    }

    public function test_admin_with_club_approves_external_only_for_own_club_by_default(): void
    {
        $adminTsv = $this->user('admin', $this->tsv);
        $booking = $this->guestRequest([], wholeHouse: true);

        $this->actingAs($adminTsv)->post(route('approvals.approve', $booking))->assertRedirect();
        $this->assertSame('pending', $booking->fresh()->status);

        $this->actingAs($adminTsv)->post(route('approvals.approve', $booking), ['as_admin' => true])->assertRedirect();
        $this->assertSame('confirmed', $booking->fresh()->status);
        Notification::assertSentOnDemand(GuestRequestAnsweredNotification::class);
    }
}
