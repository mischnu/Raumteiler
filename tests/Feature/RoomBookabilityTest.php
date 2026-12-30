<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Club;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Räume lassen sich für Gäste und für andere Vereine sperren.
 */
class RoomBookabilityTest extends TestCase
{
    use RefreshDatabase;

    private Club $schuetzen;

    private Club $musik;

    private Room $sportraum;

    private Room $saal;

    private Room $bar;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->schuetzen = Club::query()->create(['name' => 'Schützenverein', 'short_name' => 'Schützen']);
        $this->musik = Club::query()->create(['name' => 'Musikverein', 'short_name' => 'Musikanten']);
        $this->sportraum = Room::query()->create(['name' => 'Sportraum', 'color' => '#059669', 'club_id' => $this->schuetzen->id, 'price_per_hour' => 20]);
        $this->saal = Room::query()->create(['name' => 'Saal', 'color' => '#2563eb', 'club_id' => $this->musik->id, 'price_per_hour' => 30]);
        $this->bar = Room::query()->create(['name' => 'Bar', 'color' => '#d97706']);
    }

    private function user(string $role, ?Club $club): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'club_id' => $club?->id])->save();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function guestRequest(array $overrides = []): array
    {
        $day = now()->addWeeks(2)->toDateString();

        return array_merge([
            'name' => 'Erika Gast', 'email' => 'erika@example.org', 'purpose' => 'Feier',
            'room_ids' => [$this->sportraum->id], 'is_whole_house' => false,
            'start_date' => $day, 'start_time' => '14:00', 'end_date' => $day, 'end_time' => '18:00',
            'privacy' => true, 'website' => '', 'form_token' => Crypt::encryptString((string) (time() - 30)),
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function memberBooking(array $overrides = []): array
    {
        $day = now()->addWeek()->toDateString();

        return array_merge([
            'title' => 'Treffen', 'room_ids' => [$this->saal->id], 'is_whole_house' => false,
            'start_date' => $day, 'start_time' => '18:00', 'end_date' => $day, 'end_time' => '20:00',
        ], $overrides);
    }

    public function test_new_rooms_are_bookable_by_everyone(): void
    {
        $room = Room::query()->create(['name' => 'Neu', 'color' => '#000000'])->fresh();

        $this->assertTrue($room->bookable_by_guests);
        $this->assertTrue($room->bookable_by_other_clubs);
    }

    // ---------------------------------------------------------------- Gäste

    public function test_rooms_closed_for_guests_are_hidden_from_public_lists(): void
    {
        $this->sportraum->update(['bookable_by_guests' => false]);

        $this->get('/')->assertInertia(fn ($p) => $p->has('rooms', 2)->where('rooms.0.name', 'Saal')->where('rooms.1.name', 'Bar'));
        $this->get(route('public.request', ['room' => $this->sportraum->id]))
            ->assertInertia(fn ($p) => $p->has('rooms', 2)->missing('prefill.room'));
        $this->get(route('public.request', ['room' => $this->saal->id]))
            ->assertInertia(fn ($p) => $p->where('prefill.room', (string) $this->saal->id));
        $this->get($this->schuetzen->page->url())->assertInertia(fn ($p) => $p->has('club.rooms', 0));
    }

    public function test_guests_cannot_request_closed_rooms_but_still_the_whole_house(): void
    {
        $this->sportraum->update(['bookable_by_guests' => false]);

        $this->post(route('public.request.store'), $this->guestRequest())->assertSessionHasErrors('room_ids.0');
        $this->assertSame(0, Booking::query()->count());

        $this->post(route('public.request.store'), $this->guestRequest(['room_ids' => [], 'is_whole_house' => true]))
            ->assertRedirect(route('public.request.thanks'));
        $this->assertTrue(Booking::query()->sole()->is_whole_house);
    }

    public function test_price_estimate_ignores_closed_rooms(): void
    {
        $this->sportraum->update(['bookable_by_guests' => false]);
        $start = now()->addWeek()->setTime(14, 0);

        $this->postJson(route('public.estimate'), [
            'start' => $start->toIso8601String(), 'end' => $start->addHours(2)->toIso8601String(), 'room_ids' => [$this->sportraum->id],
        ])->assertOk()->assertJsonPath('price', null);
    }

    public function test_room_page_of_closed_room_is_only_visible_when_logged_in(): void
    {
        $this->sportraum->update(['bookable_by_guests' => false]);
        $url = $this->sportraum->page->url();

        $this->get($url)->assertNotFound();
        $this->get($this->saal->page->url())->assertOk();

        $this->actingAs($this->user(User::ROLE_MEMBER, $this->musik))->get($url)
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('room.bookable_by_guests', false));
        // Angemeldete sehen den Raum auch auf der Vereinsseite
        $this->get($this->schuetzen->page->url())->assertInertia(fn ($p) => $p->has('club.rooms', 1));
    }

    public function test_bookings_in_closed_rooms_stay_visible_in_public_calendar(): void
    {
        $this->sportraum->update(['bookable_by_guests' => false]);
        $booking = Booking::query()->create([
            'title' => 'Übungsschießen', 'status' => 'confirmed', 'is_title_public' => true,
            'starts_at' => now()->addDay()->setTime(19, 0), 'ends_at' => now()->addDay()->setTime(22, 0),
        ]);
        $booking->rooms()->sync([$this->sportraum->id]);

        $this->getJson(route('public.events', ['start' => now()->toIso8601String(), 'end' => now()->addWeek()->toIso8601String()]))
            ->assertOk()
            ->assertJsonPath('0.title', 'Übungsschießen')
            ->assertJsonPath('0.rooms.0', 'Sportraum');
        $this->assertStringContainsString('Übungsschießen – Sportraum', $this->get(route('feeds.public'))->getContent());
    }

    // ---------------------------------------------------------------- Andere Vereine

    public function test_room_closed_for_other_clubs_can_only_be_booked_by_own_club_and_admins(): void
    {
        $this->saal->update(['bookable_by_other_clubs' => false]);

        $this->actingAs($this->user(User::ROLE_MEMBER, $this->schuetzen))
            ->post(route('bookings.store'), $this->memberBooking())
            ->assertSessionHasErrors(['room_ids' => '„Saal“ ist nur für Mitglieder des Vereins „Musikanten“ buchbar.']);
        $this->actingAs($this->user(User::ROLE_APPROVER, $this->schuetzen))
            ->post(route('bookings.store'), $this->memberBooking())
            ->assertSessionHasErrors('room_ids');
        $this->assertSame(0, Booking::query()->count());

        $this->actingAs($this->user(User::ROLE_MEMBER, $this->musik))
            ->post(route('bookings.store'), $this->memberBooking())->assertSessionHasNoErrors();
        $this->actingAs($this->user(User::ROLE_ADMIN, $this->schuetzen))
            ->post(route('bookings.store'), $this->memberBooking(['start_time' => '21:00', 'end_time' => '22:00']))->assertSessionHasNoErrors();
        $this->assertSame(2, Booking::query()->count());
    }

    public function test_other_clubs_can_still_book_shared_rooms_and_the_whole_house(): void
    {
        $this->saal->update(['bookable_by_other_clubs' => false]);
        $member = $this->user(User::ROLE_MEMBER, $this->schuetzen);

        $this->actingAs($member)->post(route('bookings.store'), $this->memberBooking(['room_ids' => [$this->bar->id]]))->assertSessionHasNoErrors();
        $this->actingAs($member)->post(route('bookings.store'), $this->memberBooking([
            'room_ids' => [], 'is_whole_house' => true, 'start_date' => now()->addWeeks(2)->toDateString(), 'end_date' => now()->addWeeks(2)->toDateString(),
        ]))->assertSessionHasNoErrors();

        $this->assertSame(2, Booking::query()->count());
    }

    public function test_booking_form_marks_rooms_the_member_may_not_book(): void
    {
        $this->saal->update(['bookable_by_other_clubs' => false]);
        $member = $this->user(User::ROLE_MEMBER, $this->schuetzen);

        $this->actingAs($member)->get(route('bookings.create', ['room' => $this->saal->id]))
            ->assertInertia(fn ($p) => $p
                ->where('rooms.0.bookable', true)
                ->where('rooms.1.name', 'Saal')->where('rooms.1.bookable', false)
                ->where('rooms.2.bookable', true)
                ->missing('prefill.room'));
        $this->actingAs($this->user(User::ROLE_MEMBER, $this->musik))->get(route('bookings.create', ['room' => $this->saal->id]))
            ->assertInertia(fn ($p) => $p->where('rooms.1.bookable', true)->where('prefill.room', (string) $this->saal->id));
    }

    public function test_existing_booking_keeps_its_room_after_the_room_was_closed(): void
    {
        $member = $this->user(User::ROLE_MEMBER, $this->schuetzen);
        $this->actingAs($member)->post(route('bookings.store'), $this->memberBooking())->assertSessionHasNoErrors();
        $booking = Booking::query()->sole();

        $this->saal->update(['bookable_by_other_clubs' => false]);

        // Titel ändern mit unverändertem Raum bleibt möglich …
        $this->actingAs($member)->put(route('bookings.update', $booking), $this->memberBooking(['title' => 'Neuer Titel']))->assertSessionHasNoErrors();
        $this->assertSame('Neuer Titel', $booking->fresh()->title);

        // … einen gesperrten Raum neu hinzufügen dagegen nicht.
        $this->sportraum->update(['club_id' => $this->musik->id, 'bookable_by_other_clubs' => false]);
        $this->actingAs($member)->put(route('bookings.update', $booking), $this->memberBooking(['room_ids' => [$this->saal->id, $this->sportraum->id]]))
            ->assertSessionHasErrors('room_ids');
    }

    // ---------------------------------------------------------------- Verwaltung

    public function test_admin_can_set_both_switches_and_shared_rooms_stay_open_for_all_clubs(): void
    {
        $admin = $this->user(User::ROLE_ADMIN, null);

        $this->actingAs($admin)->put(route('admin.rooms.update', $this->saal), [
            'club_id' => $this->musik->id, 'name' => 'Saal', 'color' => '#2563eb',
            'is_active' => true, 'bookable_by_guests' => false, 'bookable_by_other_clubs' => false,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($this->saal->fresh()->bookable_by_guests);
        $this->assertFalse($this->saal->fresh()->bookable_by_other_clubs);

        $this->actingAs($admin)->put(route('admin.rooms.update', $this->bar), [
            'club_id' => null, 'name' => 'Bar', 'color' => '#d97706',
            'is_active' => true, 'bookable_by_guests' => true, 'bookable_by_other_clubs' => false,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($this->bar->fresh()->bookable_by_other_clubs, 'Gemeinsam genutzte Räume sind immer für alle Vereine buchbar');
    }
}
