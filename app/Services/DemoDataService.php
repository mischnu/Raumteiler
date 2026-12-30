<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingApproval;
use App\Models\BookingRequest;
use App\Models\BookingSeries;
use App\Models\Club;
use App\Models\Invitation;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Loads sample data into a running installation and removes it again (admin settings).
 *
 * Everything created here carries is_demo = true. Records are written directly, not through
 * BookingService, so no e-mails are sent. The DatabaseSeeder is still there to fill an empty
 * database for local development.
 */
class DemoDataService
{
    private const NOTE = 'Demo-Daten';

    /** Key => name, e-mail, role, position of the club */
    private const USERS = [
        'anna' => ['Anna Schütz', 'as@raumteiler.test', User::ROLE_ADMIN, 0],
        'georg' => ['Georg Schmitz', 'gs@raumteiler.test', User::ROLE_APPROVER, 0],
        'miriam' => ['Miriam Schulz', 'ms@raumteiler.test', User::ROLE_MEMBER, 0],
        'anton' => ['Anton Muski', 'am@raumteiler.test', User::ROLE_ADMIN, 1],
        'gerda' => ['Gerda Munz', 'gm@raumteiler.test', User::ROLE_APPROVER, 1],
        'manfred' => ['Manfred Mukke', 'mm@raumteiler.test', User::ROLE_MEMBER, 1],
    ];

    private User $admin;

    /** @var array<string, User> demo users created in this run */
    private array $users = [];

    private int $created = 0;

    private int $skipped = 0;

    public function __construct(
        private AvailabilityService $availability,
        private RecurrenceService $recurrence,
        private PriceCalculator $prices,
    ) {}

    /**
     * Number of demo records, or null if no demo data is loaded.
     *
     * @return array{bookings: int, rooms: int, clubs: int, users: int}|null
     */
    public function loaded(): ?array
    {
        $counts = [
            'bookings' => Booking::query()->where('is_demo', true)->count(),
            'rooms' => Room::query()->where('is_demo', true)->count(),
            'clubs' => Club::query()->where('is_demo', true)->count(),
            'users' => User::query()->where('is_demo', true)->count(),
        ];

        return array_sum($counts) > 0 ? $counts : null;
    }

    /**
     * Creates bookings and, if wanted, rooms, clubs and users. Without new rooms or clubs the
     * existing ones are used. Slots that are already taken are skipped, and so are users whose
     * e-mail address already has an account.
     *
     * @param  string|null  $password  shared password of the demo users, null = no users
     * @param  bool  $withAdmins  also create the demo admins, who have full access to real data
     * @return array{bookings: int, skipped: int, users: int, existing: list<string>}
     */
    public function load(User $admin, bool $withRooms, bool $withClubs, ?string $password = null, bool $withAdmins = false): array
    {
        $this->admin = $admin;
        $this->users = [];
        $existing = [];
        $this->created = $this->skipped = 0;

        DB::transaction(function () use ($withRooms, $withClubs, $password, $withAdmins, &$existing) {
            $clubs = $withClubs ? $this->createClubs() : Club::query()->ordered()->get();
            $rooms = $withRooms ? $this->createRooms($clubs) : Room::query()->active()->ordered()->get();
            if ($password !== null) {
                $existing = $this->createUsers($clubs, $password, $withAdmins);
            }
            $this->createBookings($rooms->values());
        });

        return ['bookings' => $this->created, 'skipped' => $this->skipped, 'users' => count($this->users), 'existing' => $existing];
    }

    /**
     * Deletes all demo records. Demo rooms and clubs that real data depends on by now are kept
     * and become regular records. Bookings made by demo users count as demo data as well.
     *
     * @return array{rooms: list<string>, clubs: list<string>} names of the records that were kept
     */
    public function delete(): array
    {
        return DB::transaction(function () {
            $userIds = User::query()->where('is_demo', true)->pluck('id');

            Booking::query()->where(fn ($q) => $q->where('is_demo', true)->orWhereIn('created_by', $userIds))->delete();
            // Deleting a series would take real bookings in it along
            BookingSeries::query()->where(fn ($q) => $q->where('is_demo', true)->orWhereIn('created_by', $userIds))
                ->whereDoesntHave('bookings')->delete();
            BookingSeries::query()->where('is_demo', true)->update(['is_demo' => false]);
            BookingRequest::query()->where('is_demo', true)->delete();
            // Before the clubs, which would count as in use otherwise
            DB::table('sessions')->whereIn('user_id', $userIds)->delete();
            User::query()->whereKey($userIds)->get()->each->delete();

            $kept = ['rooms' => [], 'clubs' => []];
            foreach (Room::query()->where('is_demo', true)->ordered()->get() as $room) {
                if ($room->bookings()->exists()) {
                    $room->forceFill(['is_demo' => false])->save();
                    $kept['rooms'][] = $room->name;
                } else {
                    $room->delete();
                }
            }
            foreach (Club::query()->where('is_demo', true)->ordered()->get() as $club) {
                $inUse = $club->users()->exists() || $club->rooms()->exists()
                    || Invitation::query()->where('club_id', $club->id)->whereNull('accepted_at')->exists();
                if ($inUse) {
                    $club->forceFill(['is_demo' => false])->save();
                    $kept['clubs'][] = $club->name;
                } else {
                    $club->delete();
                }
            }

            return $kept;
        });
    }

    /** @return Collection<int, Club> */
    private function createClubs(): Collection
    {
        return collect([
            ['name' => 'Schützenverein (Demo)', 'short_name' => 'Schützen (Demo)', 'color' => '#16a34a'],
            ['name' => 'Musikverein (Demo)', 'short_name' => 'Musikanten (Demo)', 'color' => '#e11d48'],
        ])->map(fn (array $data) => Club::query()->forceCreate([...$data, 'is_demo' => true]));
    }

    /**
     * @param  Collection<int, Club>  $clubs  at least one
     * @return list<string> addresses that already have an account and were left alone
     */
    private function createUsers(Collection $clubs, string $password, bool $withAdmins): array
    {
        $hash = Hash::make($password);
        $clubs = $clubs->values();
        $existing = [];
        foreach (self::USERS as $key => [$name, $email, $role, $club]) {
            if ($role === User::ROLE_ADMIN && ! $withAdmins) {
                continue;
            }
            if (User::query()->where('email', $email)->exists()) {
                $existing[] = $email;

                continue;
            }
            $this->users[$key] = User::query()->forceCreate([
                'name' => $name, 'email' => $email, 'password' => $hash, 'email_verified_at' => now(),
                'role' => $role, 'club_id' => ($clubs->get($club) ?? $clubs->first())->id, 'is_active' => true, 'is_demo' => true,
            ]);
        }

        return $existing;
    }

    /** Creator for a booking: the demo user, or the admin if that user wasn't created. */
    private function by(string $key): int
    {
        return ($this->users[$key] ?? $this->admin)->id;
    }

    /**
     * One room each for the first two clubs (shared if there are fewer) and a shared one.
     *
     * @param  Collection<int, Club>  $clubs
     * @return Collection<int, Room>
     */
    private function createRooms(Collection $clubs): Collection
    {
        return collect([
            ['name' => 'Sportraum (Demo)', 'club_id' => $clubs->get(0)?->id, 'capacity' => 25, 'color' => '#059669', 'price_per_hour' => 20, 'price_per_day' => 120, 'description' => 'Trainingsraum mit Umkleiden'],
            ['name' => 'Saal mit Bühne (Demo)', 'club_id' => $clubs->get(1)?->id, 'capacity' => 80, 'color' => '#2563eb', 'price_per_hour' => 35, 'price_per_day' => 250, 'description' => 'Großer Saal mit Bühne'],
            ['name' => 'Bar und Küche (Demo)', 'club_id' => null, 'capacity' => 40, 'color' => '#d97706', 'price_per_hour' => 15, 'price_per_day' => 100, 'description' => 'Bar mit angrenzender Küche'],
        ])->map(fn (array $data) => Room::query()->forceCreate([...$data, 'is_demo' => true])->refresh());
    }

    /**
     * Regular dates start two weeks ago, all other bookings are in the coming weeks.
     *
     * @param  Collection<int, Room>  $rooms
     */
    private function createBookings(Collection $rooms): void
    {
        $week = CarbonImmutable::now()->startOfWeek(CarbonImmutable::MONDAY);
        $first = $rooms->get(0);
        $second = $rooms->get(1);
        $social = $rooms->first(fn (Room $r) => $r->isShared()) ?? $rooms->last();
        $guestRoom = $social?->bookable_by_guests ? $social : $rooms->first(fn (Room $r) => $r->bookable_by_guests);

        // An empty list of rooms means the whole house
        $only = fn (?Room $room) => $room ? [$room] : [];

        if ($first) {
            $this->series('Training', 'georg', $first, $week->subWeeks(2)->addDay(), '19:00', '22:00');
        }
        if ($second) {
            $this->series('Probe', 'gerda', $second, $week->subWeeks(2)->addDays(4), '18:00', '22:00');
        }

        $this->guestBooking('Ellen Extern', 'elex@example.com', 'Geburtstagsfeier', $only($guestRoom), $week->addDays(10), '14:00', '19:00', Booking::STATUS_CONFIRMED,
            30, 'Wir feiern den 70. Geburtstag meiner Mutter mit Kaffee und Kuchen.');
        $this->book('Vereinsfest', [], $week->addDays(12), '10:00', '23:00', Booking::STATUS_CONFIRMED, ['is_title_public' => true, 'created_by' => $this->by('georg')]);
        $this->book('Jahreshauptversammlung', $only($first), $week->addWeeks(2), '18:30', '22:30', Booking::STATUS_CONFIRMED, ['created_by' => $this->by('georg')]);

        // Something to do on the approvals page
        $this->book('Spieleabend', $only($social), $week->addWeeks(2)->addDays(2), '18:00', '21:00', Booking::STATUS_PENDING, ['created_by' => $this->by('miriam')], partlyApproved: true);
        if ($second) {
            $this->book('Zusatzprobe', [$second], $week->addWeeks(3)->addDays(2), '19:00', '21:00', Booking::STATUS_PENDING, ['description' => 'Zusätzliche Probe für das Frühjahrskonzert.', 'created_by' => $this->by('manfred')]);
        }
        $this->guestBooking('Torben Tester', 'torte@example.com', 'Hochzeitsfeier', [], $week->addWeeks(5)->addDays(5), '14:00', '23:30', Booking::STATUS_PENDING,
            70, 'Wir planen unsere Hochzeit und würden gerne vorher einmal vorbeikommen.');
    }

    private function series(string $title, string $creator, Room $room, CarbonImmutable $startsOn, string $from, string $to): void
    {
        $rule = ['frequency' => 'weekly', 'interval' => 1, 'weekdays' => [$startsOn->dayOfWeekIso], 'starts_on' => $startsOn->toDateString(), 'occurrences' => 16];
        $series = BookingSeries::query()->forceCreate([...$rule, 'start_time' => $from, 'end_time' => $to, 'created_by' => $this->by($creator), 'is_demo' => true]);

        $bookings = array_filter(array_map(
            fn (CarbonImmutable $day) => $this->book($title, [$room], $day, $from, $to, Booking::STATUS_CONFIRMED, ['series_id' => $series->id, 'is_title_public' => true, 'created_by' => $series->created_by]),
            $this->recurrence->dates($rule),
        ));
        if ($bookings === []) {
            $series->delete();
        }
    }

    /**
     * @param  list<Room>  $rooms  empty = whole house
     */
    private function guestBooking(string $name, string $email, string $purpose, array $rooms, CarbonImmutable $day, string $from, string $to, string $status, int $attendees, string $message): void
    {
        $wholeHouse = $rooms === [];
        $booking = $this->book($purpose, $rooms, $day, $from, $to, $status, [
            'description' => $message, 'contact_name' => $name, 'contact_email' => $email, 'attendees' => $attendees, 'created_by' => null,
            'price' => $this->prices->estimate($day->setTimeFromTimeString($from), $day->setTimeFromTimeString($to), collect($rooms), $wholeHouse),
        ]);
        if (! $booking) {
            return;
        }

        $request = BookingRequest::query()->forceCreate([
            'name' => $name, 'email' => $email, 'purpose' => $purpose, 'attendees' => $attendees, 'message' => $message,
            'starts_at' => $booking->starts_at, 'ends_at' => $booking->ends_at, 'is_whole_house' => $wholeHouse,
            'price_estimate' => $booking->price, 'privacy_accepted_at' => now(), 'is_demo' => true,
        ]);
        $request->rooms()->sync(collect($rooms)->pluck('id'));
        $booking->update(['booking_request_id' => $request->id]);
    }

    /**
     * Creates a booking unless the slot is taken.
     *
     * @param  list<Room>  $rooms  empty = whole house
     * @param  array<string, mixed>  $extra
     */
    private function book(string $title, array $rooms, CarbonImmutable $day, string $from, string $to, string $status, array $extra = [], bool $partlyApproved = false): ?Booking
    {
        $start = $day->setTimeFromTimeString($from);
        $end = $day->setTimeFromTimeString($to);
        $roomIds = array_map(fn (Room $r) => $r->id, $rooms);
        $wholeHouse = $rooms === [];

        if ($this->availability->conflicts($start, $end, $roomIds, $wholeHouse)->isNotEmpty()) {
            $this->skipped++;

            return null;
        }

        $confirmed = $status === Booking::STATUS_CONFIRMED;
        $booking = Booking::query()->forceCreate([
            'title' => $title,
            'starts_at' => $start,
            'ends_at' => $end,
            'is_whole_house' => $wholeHouse,
            'status' => $status,
            'internal_note' => self::NOTE,
            'created_by' => $this->admin->id,
            'approved_by' => $confirmed ? $this->admin->id : null,
            'approved_at' => $confirmed ? now() : null,
            'is_demo' => true,
            ...$extra,
        ]);
        $booking->rooms()->sync($roomIds);
        $this->created++;

        // One club has approved, the others haven't yet
        $required = $partlyApproved ? $booking->load('rooms')->requiredClubIds() : [];
        if (count($required) > 1) {
            BookingApproval::query()->create(['booking_id' => $booking->id, 'club_id' => $required[0]]);
        }

        return $booking;
    }
}
