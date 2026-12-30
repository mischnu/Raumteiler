<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Notifications\BookingAwaitingApprovalNotification;
use App\Notifications\BookingStatusNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private Room $saal;

    private Room $club;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();
        $this->member = User::factory()->create();
        $this->saal = Room::query()->create(['name' => 'Saal', 'color' => '#2563eb']);
        $this->club = Room::query()->create(['name' => 'Clubraum', 'color' => '#059669']);
    }

    private function payload(array $overrides = []): array
    {
        $day = now()->addWeek()->toDateString();

        return array_merge([
            'title' => 'Probe',
            'room_ids' => [$this->saal->id],
            'is_whole_house' => false,
            'start_date' => $day,
            'start_time' => '18:00',
            'end_date' => $day,
            'end_time' => '20:00',
        ], $overrides);
    }

    public function test_member_booking_is_pending_and_admins_are_notified(): void
    {
        $this->actingAs($this->member)->post(route('bookings.store'), $this->payload())->assertRedirect();

        $booking = Booking::query()->sole();
        $this->assertSame('pending', $booking->status);
        Notification::assertSentTo($this->admin, BookingAwaitingApprovalNotification::class);
    }

    public function test_admin_booking_is_confirmed_immediately(): void
    {
        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload())->assertRedirect();

        $this->assertSame('confirmed', Booking::query()->sole()->status);
    }

    public function test_overlapping_booking_in_same_room_is_rejected(): void
    {
        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload());
        $this->actingAs($this->member)
            ->post(route('bookings.store'), $this->payload(['start_time' => '19:00', 'end_time' => '21:00']))
            ->assertSessionHasErrors('conflicts');

        $this->assertSame(1, Booking::query()->count());
    }

    public function test_adjacent_bookings_and_other_rooms_do_not_conflict(): void
    {
        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload());
        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload(['start_time' => '20:00', 'end_time' => '22:00']))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload(['room_ids' => [$this->club->id]]))->assertSessionHasNoErrors();

        $this->assertSame(3, Booking::query()->count());
    }

    public function test_whole_house_conflicts_with_any_room_and_vice_versa(): void
    {
        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload(['room_ids' => [$this->club->id]]));

        $this->actingAs($this->admin)
            ->post(route('bookings.store'), $this->payload(['is_whole_house' => true, 'room_ids' => []]))
            ->assertSessionHasErrors('conflicts');

        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload([
            'is_whole_house' => true, 'room_ids' => [], 'start_date' => now()->addWeeks(2)->toDateString(), 'end_date' => now()->addWeeks(2)->toDateString(),
        ]))->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload([
            'start_date' => now()->addWeeks(2)->toDateString(), 'end_date' => now()->addWeeks(2)->toDateString(),
        ]))->assertSessionHasErrors('conflicts');
    }

    public function test_cancelled_bookings_free_the_slot(): void
    {
        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload());
        $booking = Booking::query()->sole();
        $this->actingAs($this->admin)->post(route('bookings.cancel', $booking))->assertRedirect();

        $this->actingAs($this->member)->post(route('bookings.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(2, Booking::query()->count());
    }

    public function test_weekly_series_creates_all_occurrences(): void
    {
        $start = now()->next('Tuesday');
        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload([
            'start_date' => $start->toDateString(),
            'end_date' => $start->toDateString(),
            'recurrence' => ['frequency' => 'weekly', 'interval' => 2, 'weekdays' => [2], 'end_mode' => 'count', 'occurrences' => 4],
        ]))->assertSessionHasNoErrors();

        $bookings = Booking::query()->orderBy('starts_at')->get();
        $this->assertCount(4, $bookings);
        $this->assertNotNull($bookings->first()->series_id);
        $this->assertSame($start->addWeeks(6)->toDateString(), $bookings->last()->starts_at->toDateString());
    }

    public function test_series_conflicts_can_be_skipped(): void
    {
        $start = now()->next('Tuesday');
        // Blockiert den 2. Termin
        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload([
            'start_date' => $start->addWeek()->toDateString(), 'end_date' => $start->addWeek()->toDateString(),
        ]));

        $series = $this->payload([
            'title' => 'Serie',
            'start_date' => $start->toDateString(),
            'end_date' => $start->toDateString(),
            'recurrence' => ['frequency' => 'weekly', 'interval' => 1, 'weekdays' => [2], 'end_mode' => 'count', 'occurrences' => 3],
        ]);

        $this->actingAs($this->admin)->post(route('bookings.store'), $series)->assertSessionHasErrors('conflicts');
        $this->actingAs($this->admin)->post(route('bookings.store'), [...$series, 'skip_conflicts' => true])->assertSessionHasNoErrors();

        $this->assertSame(2, Booking::query()->where('title', 'Serie')->count());
    }

    public function test_admin_approves_and_creator_is_notified(): void
    {
        $this->actingAs($this->member)->post(route('bookings.store'), $this->payload());
        $booking = Booking::query()->sole();

        $this->actingAs($this->member)->post(route('approvals.approve', $booking))->assertForbidden();
        $this->actingAs($this->admin)->post(route('approvals.approve', $booking))->assertRedirect();

        $this->assertSame('confirmed', $booking->fresh()->status);
        Notification::assertSentTo($this->member, BookingStatusNotification::class);
    }

    public function test_member_cannot_edit_foreign_booking(): void
    {
        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload());
        $booking = Booking::query()->sole();

        $this->actingAs($this->member)->get(route('bookings.edit', $booking))->assertForbidden();
        $this->actingAs($this->member)->put(route('bookings.update', $booking), $this->payload(['title' => 'Hack']))->assertForbidden();
        $this->actingAs($this->member)->post(route('bookings.cancel', $booking))->assertForbidden();
    }

    public function test_member_edit_of_confirmed_booking_requires_new_approval(): void
    {
        $this->actingAs($this->member)->post(route('bookings.store'), $this->payload());
        $booking = Booking::query()->sole();
        $this->actingAs($this->admin)->post(route('approvals.approve', $booking));

        $this->actingAs($this->member)->put(route('bookings.update', $booking), $this->payload(['end_time' => '21:00']))->assertSessionHasNoErrors();

        $this->assertSame('pending', $booking->fresh()->status);
    }

    public function test_members_cannot_set_prices(): void
    {
        $this->actingAs($this->member)->post(route('bookings.store'), $this->payload(['price' => 10]))->assertSessionHasErrors('price');
    }

    public function test_end_must_be_after_start(): void
    {
        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload(['end_time' => '17:00']))->assertSessionHasErrors('end_time');
    }

    public function test_calendar_events_endpoint_returns_details_for_members(): void
    {
        $this->actingAs($this->admin)->post(route('bookings.store'), $this->payload(['title' => 'Vorstand']));

        $this->actingAs($this->member)
            ->getJson(route('calendar.events', ['start' => now()->toIso8601String(), 'end' => now()->addMonth()->toIso8601String()]))
            ->assertOk()
            ->assertJsonPath('0.title', 'Vorstand')
            ->assertJsonPath('0.can_edit', false);
    }
}
