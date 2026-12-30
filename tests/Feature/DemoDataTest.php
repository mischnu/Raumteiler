<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingApproval;
use App\Models\BookingRequest;
use App\Models\BookingSeries;
use App\Models\Club;
use App\Models\Page;
use App\Models\Room;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\DemoDataService;
use App\Support\Approvals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($this->admin);
    }

    private function room(string $name, ?Club $club = null): Room
    {
        return Room::query()->create(['name' => $name, 'color' => '#000000', 'club_id' => $club?->id]);
    }

    private function realBooking(array $attributes, array $rooms = []): Booking
    {
        $booking = Booking::query()->create(['title' => 'Echt', 'status' => 'confirmed', 'created_by' => $this->admin->id, ...$attributes]);
        $booking->rooms()->sync(collect($rooms)->pluck('id'));

        return $booking;
    }

    private function load(bool $rooms, bool $clubs): void
    {
        $this->post(route('admin.demo.store'), ['rooms' => $rooms, 'clubs' => $clubs])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function assertNoOverlaps(): void
    {
        Booking::query()->blocking()->with('rooms')->get()->each(function (Booking $b) {
            $conflicts = app(AvailabilityService::class)->conflicts($b->starts_at, $b->ends_at, $b->rooms->pluck('id')->all(), $b->is_whole_house, [$b->id]);
            $this->assertTrue($conflicts->isEmpty(), "Overlap: {$b->title} on {$b->starts_at}");
        });
    }

    public function test_loads_and_deletes_everything_on_an_empty_installation(): void
    {
        $pages = Page::query()->count();
        $this->load(rooms: true, clubs: true);

        $this->assertSame(2, Club::query()->count());
        $this->assertSame(3, Room::query()->count());
        $this->assertSame(1, Room::query()->whereNull('club_id')->count());
        $this->assertGreaterThan(30, Booking::query()->count());
        $this->assertSame(0, Booking::query()->where('is_demo', false)->count());
        $this->assertNoOverlaps();
        // One booking is waiting for the second club only, guests are waiting as well
        $this->assertSame(1, BookingApproval::query()->count());
        $this->assertSame(3, Approvals::pendingFor($this->admin)->count());
        $this->assertSame(1, Booking::query()->externalPending()->count());
        Notification::assertNothingSent();
        Mail::assertNothingOutgoing();

        $this->delete(route('admin.demo.destroy'))->assertRedirect()->assertSessionHas('success', 'Demo-Daten gelöscht.');

        foreach ([Club::class, Room::class, Booking::class, BookingSeries::class, BookingRequest::class, BookingApproval::class] as $model) {
            $this->assertSame(0, $model::query()->count(), $model);
        }
        $this->assertSame($pages, Page::query()->count());
        $this->assertSame(1, User::query()->count());
    }

    public function test_bookings_use_existing_rooms_and_skip_taken_slots(): void
    {
        $club = Club::query()->create(['name' => 'TSV', 'color' => '#0ea5e9']);
        $gym = $this->room('Halle', $club);
        $this->room('Saal');
        $taken = now()->startOfWeek()->addWeek()->addDay();
        $real = $this->realBooking(['starts_at' => $taken->copy()->setTime(18, 0), 'ends_at' => $taken->copy()->setTime(20, 0)], [$gym]);

        $this->load(rooms: false, clubs: false);

        $this->assertSame(1, Club::query()->count());
        $this->assertSame(2, Room::query()->count());
        $this->assertSame(15, Booking::query()->where('title', 'Training')->count());
        $this->assertNoOverlaps();

        $this->delete(route('admin.demo.destroy'));
        $this->assertSame([$real->id], Booking::query()->pluck('id')->all());
        $this->assertSame(2, Room::query()->count());
    }

    public function test_without_any_rooms_only_the_whole_house_is_booked(): void
    {
        $this->load(rooms: false, clubs: false);

        $this->assertGreaterThan(0, Booking::query()->count());
        $this->assertSame(0, Booking::query()->where('is_whole_house', false)->count());
        $this->assertSame(0, BookingSeries::query()->count());
    }

    public function test_new_rooms_are_assigned_to_existing_clubs(): void
    {
        $club = Club::query()->create(['name' => 'TSV', 'color' => '#0ea5e9']);

        $this->load(rooms: true, clubs: false);

        $this->assertSame(1, $club->rooms()->count());
        $this->assertSame(2, Room::query()->whereNull('club_id')->count());
    }

    public function test_demo_guests_only_get_rooms_open_to_guests(): void
    {
        $this->room('Intern')->update(['bookable_by_guests' => false]);

        $this->load(rooms: false, clubs: false);

        $this->assertTrue(Booking::query()->where('title', 'Geburtstagsfeier')->sole()->is_whole_house);
    }

    public function test_demo_rooms_and_clubs_in_real_use_are_kept(): void
    {
        $this->load(rooms: true, clubs: true);
        $room = Room::query()->where('name', 'Sportraum (Demo)')->sole();
        $member = User::factory()->create();
        $music = Club::query()->where('name', 'Musikverein (Demo)')->sole();
        $member->forceFill(['club_id' => $music->id])->save();
        $real = $this->realBooking(['starts_at' => now()->addMonths(8), 'ends_at' => now()->addMonths(8)->addHour()], [$room]);

        $this->delete(route('admin.demo.destroy'))->assertRedirect();

        $this->assertSame([$real->id], Booking::query()->pluck('id')->all());
        $this->assertSame([$room->id], $real->rooms()->pluck('rooms.id')->all());
        // The room keeps its club, the member keeps theirs
        $this->assertSame([$room->id], Room::query()->pluck('id')->all());
        $this->assertSame(2, Club::query()->count());
        $this->assertSame($music->id, $member->fresh()->club_id);
        $this->assertStringContainsString('Sportraum (Demo)', session('success'));
        // They are regular records now
        $this->assertNull(app(DemoDataService::class)->loaded());
    }

    public function test_real_booking_in_a_demo_series_survives(): void
    {
        $this->load(rooms: true, clubs: false);
        $booking = Booking::query()->where('title', 'Training')->latest('starts_at')->first();
        $booking->forceFill(['is_demo' => false])->save();

        $this->delete(route('admin.demo.destroy'));

        $this->assertSame([$booking->id], Booking::query()->pluck('id')->all());
    }

    public function test_cannot_be_loaded_twice(): void
    {
        $this->load(rooms: true, clubs: false);
        $count = Booking::query()->count();

        $this->post(route('admin.demo.store'), ['rooms' => true])->assertSessionHasErrors('demo');

        $this->assertSame($count, Booking::query()->count());
    }

    public function test_settings_page_shows_state(): void
    {
        $this->get(route('admin.settings.edit'))->assertInertia(fn ($p) => $p->where('demo', null)->where('hasRooms', false));
        $this->load(rooms: true, clubs: true);
        $this->get(route('admin.settings.edit'))->assertInertia(fn ($p) => $p->where('demo.rooms', 3)->where('demo.clubs', 2)->where('hasRooms', true));
    }

    private function loadUsers(array $data = []): TestResponse
    {
        return $this->post(route('admin.demo.store'), ['rooms' => true, 'clubs' => true, 'users' => true, 'password' => 'Geheim12345', ...$data]);
    }

    public function test_creates_users_with_a_shared_password_and_deletes_them(): void
    {
        $this->loadUsers()->assertSessionHasNoErrors();

        $users = User::query()->where('is_demo', true)->get();
        $this->assertEqualsCanonicalizing(['gs@raumteiler.test', 'ms@raumteiler.test', 'gm@raumteiler.test', 'mm@raumteiler.test'], $users->pluck('email')->all());
        $this->assertSame(0, $users->where('role', 'admin')->count());
        $users->each(fn (User $u) => $this->assertTrue(Hash::check('Geheim12345', $u->password)));
        $this->assertSame(2, $users->pluck('club_id')->unique()->count());
        // Bookings belong to the matching user, guests have none
        $this->assertSame('Miriam Schulz', Booking::query()->where('title', 'Spieleabend')->sole()->creator->name);
        $this->assertSame(0, Booking::query()->where('created_by', $this->admin->id)->count());
        $this->assertEqualsCanonicalizing(['elex@example.com', 'torte@example.com'], BookingRequest::query()->pluck('email')->all());
        $this->assertStringNotContainsString('Geheim12345', ActivityLog::query()->get()->toJson());

        // What demo users create themselves goes as well
        $real = $this->realBooking(['starts_at' => now()->addMonths(8), 'ends_at' => now()->addMonths(8)->addHour()]);
        $this->realBooking(['starts_at' => now()->addMonths(9), 'ends_at' => now()->addMonths(9)->addHour(), 'created_by' => $users->first()->id]);

        $this->delete(route('admin.demo.destroy'))->assertSessionHas('success', 'Demo-Daten gelöscht.');
        $this->assertSame([$this->admin->id], User::query()->pluck('id')->all());
        $this->assertSame([$real->id], Booking::query()->pluck('id')->all());
        $this->assertSame(0, Club::query()->count());
    }

    public function test_demo_admins_are_optional_and_cannot_delete_the_demo_data(): void
    {
        $this->loadUsers(['admins' => true])->assertSessionHasNoErrors();
        $this->assertSame(6, User::query()->where('is_demo', true)->count());

        $anna = User::query()->where('email', 'as@raumteiler.test')->sole();
        $this->actingAs($anna)->delete(route('admin.demo.destroy'))->assertSessionHasErrors('demo');
        $this->assertModelExists($anna);
    }

    public function test_existing_accounts_stay_untouched(): void
    {
        $club = Club::query()->create(['name' => 'TSV', 'color' => '#0ea5e9']);
        $georg = User::factory()->create(['email' => 'gs@raumteiler.test']);
        $before = $georg->fresh()->getAttributes();

        $this->loadUsers(['clubs' => false])->assertSessionHasNoErrors();

        $this->assertStringContainsString('gs@raumteiler.test', session('success'));
        $this->assertSame($before, $georg->fresh()->getAttributes());
        $this->assertSame(3, $club->users()->count());
        $this->delete(route('admin.demo.destroy'));
        $this->assertModelExists($georg);
        $this->assertModelExists($club);
    }

    public function test_users_need_a_valid_password_and_a_club(): void
    {
        $this->loadUsers(['password' => ''])->assertSessionHasErrors('password');
        $this->loadUsers(['password' => 'kurz'])->assertSessionHasErrors('password');
        $this->loadUsers(['clubs' => false])->assertSessionHasErrors('users');

        $this->assertNull(app(DemoDataService::class)->loaded());
    }

    public function test_demo_users_get_no_mail_and_do_not_replace_real_approvers(): void
    {
        $club = Club::query()->create(['name' => 'TSV', 'color' => '#0ea5e9']);
        $this->loadUsers(['clubs' => false, 'admins' => true]);

        $this->assertNull(User::query()->where('is_demo', true)->first()->routeNotificationFor('mail'));
        $this->assertSame($this->admin->email, $this->admin->routeNotificationFor('mail'));
        // The club only has demo approvers, so the real admin is informed
        $this->assertTrue(Approvals::recipientsFor([$club->id])->contains($this->admin));
    }

    public function test_only_admins(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.demo.store'))->assertForbidden();
        $this->delete(route('admin.demo.destroy'))->assertForbidden();
        $this->assertSame(0, Booking::query()->count());
    }
}
