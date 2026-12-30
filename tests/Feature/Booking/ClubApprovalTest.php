<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Club;
use App\Models\Room;
use App\Models\User;
use App\Notifications\BookingAwaitingApprovalNotification;
use App\Notifications\BookingStatusNotification;
use App\Support\BookingPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Genehmigungen bei mehreren Vereinen:
 * Vereinsraum → Genehmiger dieses Vereins; gemeinsam genutzt / ganzes Haus → alle Vereine.
 */
class ClubApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Club $tsv;

    private Club $chor;

    private User $admin;

    private User $approverTsv;

    private User $approverChor;

    private User $memberTsv;

    private Room $tsvRoom;

    private Room $chorRoom;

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
        $this->memberTsv = $this->user('member', $this->tsv);

        $this->tsvRoom = Room::query()->create(['name' => 'Clubraum', 'color' => '#000000', 'club_id' => $this->tsv->id]);
        $this->chorRoom = Room::query()->create(['name' => 'Küche', 'color' => '#000000', 'club_id' => $this->chor->id]);
        $this->shared = Room::query()->create(['name' => 'Saal', 'color' => '#000000']);
    }

    private function user(string $role, ?Club $club = null): User
    {
        $u = User::factory()->create();
        $u->forceFill(['role' => $role, 'club_id' => $club?->id])->save();

        return $u->fresh();
    }

    private function book(User $user, array $rooms, array $overrides = []): Booking
    {
        $day = now()->addWeek()->toDateString();
        $this->actingAs($user)->post(route('bookings.store'), array_merge([
            'title' => 'Termin',
            'room_ids' => array_map(fn (Room $r) => $r->id, $rooms),
            'is_whole_house' => false,
            'start_date' => $day, 'start_time' => '18:00',
            'end_date' => $day, 'end_time' => '20:00',
        ], $overrides))->assertSessionHasNoErrors();

        return Booking::query()->latest('id')->first();
    }

    public function test_club_room_needs_only_that_clubs_approver(): void
    {
        $booking = $this->book($this->memberTsv, [$this->tsvRoom]);
        $this->assertSame('pending', $booking->status);

        $this->actingAs($this->approverChor)->post(route('approvals.approve', $booking))->assertForbidden();
        $this->actingAs($this->approverTsv)->post(route('approvals.approve', $booking))->assertRedirect();

        $this->assertSame('confirmed', $booking->fresh()->status);
        Notification::assertSentTo($this->memberTsv, BookingStatusNotification::class);
    }

    public function test_shared_room_needs_approval_of_every_club(): void
    {
        $booking = $this->book($this->memberTsv, [$this->shared]);

        $this->actingAs($this->approverTsv)->post(route('approvals.approve', $booking))->assertRedirect();
        $this->assertSame('pending', $booking->fresh()->status);
        $this->assertSame([$this->tsv->id], $booking->fresh()->approvedClubIds());
        Notification::assertNotSentTo($this->memberTsv, BookingStatusNotification::class);

        // derselbe Verein kann nicht doppelt zustimmen
        $this->actingAs($this->approverTsv)->post(route('approvals.approve', $booking))->assertForbidden();

        $this->actingAs($this->approverChor)->post(route('approvals.approve', $booking))->assertRedirect();
        $this->assertSame('confirmed', $booking->fresh()->status);
        Notification::assertSentTo($this->memberTsv, BookingStatusNotification::class);
    }

    public function test_whole_house_needs_all_clubs(): void
    {
        $booking = $this->book($this->memberTsv, [], ['is_whole_house' => true]);

        $this->assertEqualsCanonicalizing([$this->tsv->id, $this->chor->id], $booking->fresh()->requiredClubIds());
    }

    public function test_mixed_rooms_need_each_owning_club(): void
    {
        $booking = $this->book($this->memberTsv, [$this->tsvRoom, $this->chorRoom]);

        $this->assertEqualsCanonicalizing([$this->tsv->id, $this->chor->id], $booking->fresh()->requiredClubIds());
    }

    public function test_admin_can_approve_everything_alone(): void
    {
        $booking = $this->book($this->memberTsv, [$this->shared]);

        $this->actingAs($this->admin)->post(route('approvals.approve', $booking))->assertRedirect();

        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_approvers_own_booking_is_auto_approved_for_their_club(): void
    {
        $own = $this->book($this->approverTsv, [$this->tsvRoom]);
        $this->assertSame('confirmed', $own->status);

        $shared = $this->book($this->approverTsv, [$this->shared], ['start_time' => '20:00', 'end_time' => '22:00']);
        $this->assertSame('pending', $shared->status);
        $this->assertSame([$this->tsv->id], $shared->fresh()->approvedClubIds());

        // Nur der fehlende Verein wird benachrichtigt
        Notification::assertSentTo($this->approverChor, BookingAwaitingApprovalNotification::class);
        Notification::assertNotSentTo($this->approverTsv, BookingAwaitingApprovalNotification::class);
    }

    public function test_only_approvers_of_affected_clubs_are_notified(): void
    {
        $this->book($this->memberTsv, [$this->tsvRoom]);

        Notification::assertSentTo($this->approverTsv, BookingAwaitingApprovalNotification::class);
        Notification::assertNotSentTo($this->approverChor, BookingAwaitingApprovalNotification::class);
        Notification::assertNotSentTo($this->admin, BookingAwaitingApprovalNotification::class);
    }

    public function test_admins_are_notified_if_club_has_no_approver(): void
    {
        $this->approverChor->forceFill(['is_active' => false])->save();

        $this->book($this->memberTsv, [$this->chorRoom]);

        Notification::assertSentTo($this->admin, BookingAwaitingApprovalNotification::class);
    }

    public function test_any_required_club_can_reject(): void
    {
        $shared = $this->book($this->memberTsv, [$this->shared]);
        $tsvOnly = $this->book($this->memberTsv, [$this->tsvRoom], ['start_time' => '20:00', 'end_time' => '22:00']);

        $this->actingAs($this->approverChor)->post(route('approvals.reject', $tsvOnly))->assertForbidden();
        $this->actingAs($this->approverChor)->post(route('approvals.reject', $shared), ['reason' => 'Chorprobe'])->assertRedirect();

        $this->assertSame('rejected', $shared->fresh()->status);
        $this->assertSame('pending', $tsvOnly->fresh()->status);
    }

    public function test_approvers_can_edit_and_cancel_bookings_of_their_club(): void
    {
        $memberChor = $this->user('member', $this->chor);
        $inTsvRoom = $this->book($memberChor, [$this->tsvRoom]);
        $inChorRoom = $this->book($memberChor, [$this->chorRoom]);

        $this->actingAs($this->approverTsv)->get(route('bookings.edit', $inTsvRoom))->assertOk();
        $this->actingAs($this->approverTsv)->get(route('bookings.edit', $inChorRoom))->assertForbidden();

        $this->actingAs($this->approverTsv)->post(route('bookings.cancel', $inChorRoom))->assertForbidden();
        $this->actingAs($this->approverTsv)->post(route('bookings.cancel', $inTsvRoom))->assertRedirect();
        $this->assertSame('cancelled', $inTsvRoom->fresh()->status);
    }

    public function test_member_changes_reset_approvals(): void
    {
        $booking = $this->book($this->memberTsv, [$this->shared]);
        $this->actingAs($this->approverTsv)->post(route('approvals.approve', $booking));
        $this->actingAs($this->approverChor)->post(route('approvals.approve', $booking));
        $this->assertSame('confirmed', $booking->fresh()->status);

        $day = now()->addWeek()->toDateString();
        $this->actingAs($this->memberTsv)->put(route('bookings.update', $booking), [
            'title' => 'Termin', 'room_ids' => [$this->shared->id],
            'start_date' => $day, 'start_time' => '18:00', 'end_date' => $day, 'end_time' => '21:00',
        ])->assertSessionHasNoErrors();

        $fresh = $booking->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertSame([], $fresh->approvedClubIds());
    }

    public function test_changing_only_the_title_keeps_approval(): void
    {
        $booking = $this->book($this->memberTsv, [$this->tsvRoom]);
        $this->actingAs($this->approverTsv)->post(route('approvals.approve', $booking));

        $day = now()->addWeek()->toDateString();
        $this->actingAs($this->memberTsv)->put(route('bookings.update', $booking), [
            'title' => 'Neuer Titel', 'room_ids' => [$this->tsvRoom->id],
            'start_date' => $day, 'start_time' => '18:00', 'end_date' => $day, 'end_time' => '20:00',
        ])->assertSessionHasNoErrors();

        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_approvals_page_lists_only_relevant_bookings(): void
    {
        $this->book($this->memberTsv, [$this->tsvRoom]);
        $this->book($this->memberTsv, [$this->chorRoom], ['start_time' => '20:00', 'end_time' => '22:00']);

        $this->actingAs($this->approverTsv)->get(route('approvals.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('approvals/Index')->has('groups', 1));

        $this->actingAs($this->admin)->get(route('approvals.index'))
            ->assertInertia(fn ($page) => $page->has('groups', 2));

        $this->actingAs($this->memberTsv)->get(route('approvals.index'))->assertForbidden();
    }

    public function test_approvers_have_no_admin_rights(): void
    {
        $this->actingAs($this->approverTsv)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($this->approverTsv)->put(route('admin.users.update', $this->memberTsv), ['role' => 'approver', 'club_id' => $this->tsv->id, 'is_active' => true])
            ->assertForbidden();
        $this->actingAs($this->approverTsv)->get(route('admin.clubs.index'))->assertForbidden();
        $this->actingAs($this->approverTsv)->post(route('admin.rooms.store'), ['name' => 'X', 'color' => '#000000'])->assertForbidden();
    }

    public function test_admin_manages_clubs_and_assigns_rooms(): void
    {
        $this->actingAs($this->admin)->post(route('admin.clubs.store'), ['name' => 'Schützen', 'color' => '#16a34a'])->assertSessionHasNoErrors();
        $club = Club::query()->where('name', 'Schützen')->sole();

        $this->actingAs($this->admin)->put(route('admin.rooms.update', $this->shared), [
            'name' => 'Saal', 'color' => '#000000', 'club_id' => $club->id, 'is_active' => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame($club->id, $this->shared->fresh()->club_id);

        // Verein mit Räumen kann nicht gelöscht werden
        $this->actingAs($this->admin)->delete(route('admin.clubs.destroy', $club))->assertSessionHasErrors('club');

        $this->actingAs($this->admin)->put(route('admin.rooms.update', $this->shared), [
            'name' => 'Saal', 'color' => '#000000', 'club_id' => null, 'is_active' => true,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->delete(route('admin.clubs.destroy', $club))->assertSessionHasNoErrors();
    }

    public function test_admin_with_club_approves_only_for_own_club_by_default(): void
    {
        $adminTsv = $this->user('admin', $this->tsv);
        $booking = $this->book($this->memberTsv, [$this->shared]);

        $this->actingAs($adminTsv)->post(route('approvals.approve', $booking))->assertRedirect();

        $fresh = $booking->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertSame([$this->tsv->id], $fresh->approvedClubIds());
    }

    public function test_admin_with_club_can_approve_for_everyone_with_flag(): void
    {
        $adminTsv = $this->user('admin', $this->tsv);
        $booking = $this->book($this->memberTsv, [$this->shared]);

        $this->actingAs($adminTsv)->post(route('approvals.approve', $booking), ['as_admin' => true])->assertRedirect();

        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_admin_with_club_needs_flag_when_own_club_is_not_involved(): void
    {
        $adminTsv = $this->user('admin', $this->tsv);
        $booking = $this->book($this->memberTsv, [$this->chorRoom]);

        $this->actingAs($adminTsv)->post(route('approvals.approve', $booking))->assertSessionHasErrors('approve');
        $this->assertSame('pending', $booking->fresh()->status);

        $this->actingAs($adminTsv)->post(route('approvals.approve', $booking), ['as_admin' => true])->assertSessionHasNoErrors();
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_admin_without_club_always_approves_for_everyone(): void
    {
        $booking = $this->book($this->memberTsv, [$this->shared]);

        $this->actingAs($this->admin)->post(route('approvals.approve', $booking), ['as_admin' => false])->assertRedirect();

        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_presenter_offers_both_modes_to_admin_with_club(): void
    {
        $adminTsv = $this->user('admin', $this->tsv);
        $booking = $this->book($this->memberTsv, [$this->shared]);
        $data = BookingPresenter::member($booking->fresh(['rooms', 'approvals']), $adminTsv);

        $this->assertTrue($data['can_approve_club']);
        $this->assertTrue($data['can_approve_admin']);

        $data = BookingPresenter::member($booking->fresh(['rooms', 'approvals']), $this->approverTsv);
        $this->assertTrue($data['can_approve_club']);
        $this->assertFalse($data['can_approve_admin']);
    }

    public function test_admin_with_club_is_notified_as_approver_of_that_club(): void
    {
        $this->approverChor->forceFill(['role' => 'member'])->save();
        $adminChor = $this->user('admin', $this->chor);

        $this->book($this->memberTsv, [$this->chorRoom]);

        Notification::assertSentTo($adminChor, BookingAwaitingApprovalNotification::class);
        // Verein ist durch den Admin abgedeckt -> kein Rundruf an alle Admins
        Notification::assertNotSentTo($this->admin, BookingAwaitingApprovalNotification::class);
    }

    public function test_admin_with_club_creates_shared_booking_only_for_own_club(): void
    {
        $adminTsv = $this->user('admin', $this->tsv);

        $booking = $this->book($adminTsv, [$this->shared]);

        $this->assertSame('pending', $booking->status);
        $this->assertSame([$this->tsv->id], $booking->fresh()->approvedClubIds());
        Notification::assertSentTo($this->approverChor, BookingAwaitingApprovalNotification::class);
    }

    public function test_admin_with_club_creates_booking_for_everyone_with_flag(): void
    {
        $adminTsv = $this->user('admin', $this->tsv);

        $booking = $this->book($adminTsv, [$this->shared], ['as_admin' => true]);

        $this->assertSame('confirmed', $booking->status);
    }

    public function test_admin_with_club_booking_in_own_room_is_confirmed_immediately(): void
    {
        $adminTsv = $this->user('admin', $this->tsv);

        $this->assertSame('confirmed', $this->book($adminTsv, [$this->tsvRoom])->fresh()->status);
    }

    public function test_as_admin_flag_on_booking_is_ignored_for_approvers(): void
    {
        $booking = $this->book($this->approverTsv, [$this->shared], ['as_admin' => true]);

        $this->assertSame('pending', $booking->status);
    }
}
