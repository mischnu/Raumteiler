<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\BookingApproval;
use App\Models\BookingRequest;
use App\Models\BookingSeries;
use App\Models\Club;
use App\Models\Media;
use App\Models\Page;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Services\MediaService;
use App\Services\PriceCalculator;
use App\Services\RecurrenceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Demo-Daten für die lokale Entwicklung (php artisan migrate:fresh --seed).
 * Alle Termine liegen relativ zur aktuellen Woche.
 *
 * Zugänge – Passwort jeweils: password (bzw. DEMO_PASSWORD aus der .env)
 *   as@raumteiler.test   Anna Schütz      Admin, Schützen
 *   gs@raumteiler.test   Georg Schmitz    Genehmiger, Schützen
 *   ms@raumteiler.test   Miriam Schulz    Mitglied, Schützen
 *   am@raumteiler.test   Anton Muski      Admin, Musikanten
 *   gm@raumteiler.test   Gerda Munz       Genehmigerin, Musikanten
 *   mm@raumteiler.test   Manfred Mukke   Mitglied, Musikanten
 */
class DatabaseSeeder extends Seeder
{
    private CarbonImmutable $monday;

    private Club $schuetzen;

    private Club $musikanten;

    private Room $sportraum;

    private Room $saal;

    private Room $bar;

    public function run(): void
    {
        $this->demoPassword(); // bricht im Produktivbetrieb ohne eigenes Passwort ab, bevor etwas angelegt wird
        $this->monday = CarbonImmutable::now()->startOfWeek();

        $this->settings();
        $this->clubsAndRooms();
        $users = $this->users();
        $this->series($users);
        $this->singleBookings($users);
        $this->requests($users);
        $this->pages();
    }

    /**
     * Inhalte für Startseite, Raum-, Vereins- und eine eigene Seite – mit Platzhalterbildern.
     */
    private function pages(): void
    {
        $img = fn (string $name, array $from, array $to) => $this->placeholder($name, $from, $to);
        $hero = $img('vereinsheim.jpg', [79, 70, 229], [14, 165, 233]);
        $gallery = [
            $img('sportraum.jpg', [5, 150, 105], [167, 243, 208]),
            $img('saal.jpg', [37, 99, 235], [147, 197, 253]),
            $img('bar.jpg', [217, 119, 6], [253, 230, 138]),
            $img('vereinsfest.jpg', [219, 39, 119], [251, 207, 232]),
            $img('garten.jpg', [101, 163, 13], [217, 249, 157]),
        ];

        Page::home()->update([
            'title' => 'Herzlich willkommen',
            'intro' => 'Das Vereinsheim Musterstadt ist der Treffpunkt von Schützenverein und Musikverein – und steht auch dir für Feiern und Veranstaltungen offen.',
            'cover_media_id' => $hero->id,
            'blocks' => [
                ['type' => 'text', 'text' => '## Ein Haus, zwei Vereine
Der **Schützenverein** und der **Musikverein** teilen sich das Heim. Sportraum, Saal und Bar können einzeln oder als *ganzes Vereinsheim* gebucht werden.

- Saal mit Bühne für bis zu 80 Personen
- Sportraum mit Schießständen für bis zu 25 Personen
- Bar und Küche für bis zu 40 Personen'],
                ['type' => 'gallery', 'media_ids' => collect($gallery)->pluck('id')->all(), 'caption' => 'Eindrücke aus dem Vereinsheim (Demo-Bilder)'],
            ],
        ]);

        $covers = [$this->sportraum->id => $gallery[0], $this->saal->id => $gallery[1], $this->bar->id => $gallery[2]];
        foreach (Room::query()->with('page')->get() as $room) {
            $cover = $covers[$room->id] ?? $gallery[0];
            $room->page?->update([
                'cover_media_id' => $cover->id,
                'blocks' => [
                    ['type' => 'text', 'text' => "## Ausstattung
Platz für {$room->capacity} Personen, WLAN und Heizung sind inklusive. Endreinigung nach Absprache."],
                    ['type' => 'gallery', 'media_ids' => [$cover->id, $gallery[3]->id]],
                ],
            ]);
        }

        $this->schuetzen->page?->update([
            'intro' => 'Sportschießen, Brauchtum und Geselligkeit.',
            'blocks' => [['type' => 'text', 'text' => 'Übungsschießen ist jeden **Dienstag von 19 bis 22 Uhr** im Sportraum. Gäste sind jederzeit willkommen!

[Mehr über uns](https://example.org)']],
        ]);
        $this->musikanten->page?->update([
            'intro' => 'Blasmusik für Musterstadt und Umgebung.',
            'blocks' => [['type' => 'text', 'text' => 'Wir proben jeden **Freitag von 18 bis 22 Uhr** im Saal mit Bühne. Neue Musikantinnen und Musikanten sind herzlich willkommen!']],
        ]);

        Page::query()->create([
            'type' => Page::TYPE_CUSTOM, 'slug' => 'anfahrt', 'title' => 'Anfahrt', 'show_in_menu' => true, 'is_published' => true,
            'intro' => 'So findest du zu uns.',
            'blocks' => [['type' => 'text', 'text' => '**Musterstraße 1, 12345 Musterstadt**

Parkplätze gibt es direkt am Heim. Mit dem Bus erreichst du uns über die Haltestelle *Musterstadt Marktplatz* (5 Minuten Fußweg).']],
        ]);
    }

    /**
     * Erzeugt ein einfaches Platzhalterbild (Farbverlauf) und speichert es über die Mediathek.
     *
     * @param  array{0:int,1:int,2:int}  $from
     * @param  array{0:int,1:int,2:int}  $to
     */
    private function placeholder(string $name, array $from, array $to): Media
    {
        $w = 1600;
        $h = 1000;
        $im = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y++) {
            $t = $y / $h;
            $c = imagecolorallocate($im, ...array_map(fn ($i) => (int) ($from[$i] + ($to[$i] - $from[$i]) * $t), [0, 1, 2]));
            imageline($im, 0, $y, $w, $y, $c);
        }
        // Dezente Formen, damit es nach „Bild“ aussieht
        $white = imagecolorallocatealpha($im, 255, 255, 255, 100);
        imagefilledellipse($im, (int) ($w * 0.75), (int) ($h * 0.3), 500, 500, $white);
        imagefilledpolygon($im, [300, 700, 650, 380, 1000, 700], $white);
        imagefilledrectangle($im, 380, 700, 920, 960, $white);

        $tmp = tempnam(sys_get_temp_dir(), 'raumteiler');
        imagejpeg($im, $tmp, 85);
        imagedestroy($im);

        try {
            return app(MediaService::class)->store(new UploadedFile($tmp, $name, 'image/jpeg', null, true));
        } finally {
            @unlink($tmp);
        }
    }

    private function settings(): void
    {
        Setting::put([
            'house_name' => 'Vereinsheim Musterstadt',
            'contact_email' => 'kontakt@raumteiler.test',
            'address' => 'Musterstraße 1, 12345 Musterstadt',
            'whole_house_price_per_hour' => '50',
            'whole_house_price_per_day' => '400',
            'imprint' => "Demo-Impressum\n\nSchützenverein und Musikverein\nMusterstraße 1\n12345 Musterstadt",
            'privacy' => "Demo-Datenschutzerklärung\n\nHier steht später die Datenschutzerklärung des Vereinsheims.",
        ]);
    }

    private function clubsAndRooms(): void
    {
        $this->schuetzen = Club::query()->create(['name' => 'Schützenverein', 'short_name' => 'Schützen', 'color' => '#16a34a', 'sort_order' => 1]);
        $this->musikanten = Club::query()->create(['name' => 'Musikverein', 'short_name' => 'Musikanten', 'color' => '#e11d48', 'sort_order' => 2]);

        $this->sportraum = Room::query()->create([
            'name' => 'Sportraum mit Schießständen', 'club_id' => $this->schuetzen->id, 'capacity' => 25, 'color' => '#059669',
            'price_per_hour' => 20, 'price_per_day' => 120, 'sort_order' => 1, 'description' => 'Trainingsraum der Schützen mit fünf Luftgewehr-Ständen',
        ]);
        $this->saal = Room::query()->create([
            'name' => 'Saal mit Bühne', 'club_id' => $this->musikanten->id, 'capacity' => 80, 'color' => '#2563eb',
            'price_per_hour' => 35, 'price_per_day' => 250, 'sort_order' => 2, 'description' => 'Großer Saal mit Bühne, Probenraum des Musikvereins',
        ]);
        $this->bar = Room::query()->create([
            'name' => 'Bar und Küche', 'club_id' => null, 'capacity' => 40, 'color' => '#d97706',
            'price_per_hour' => 15, 'price_per_day' => 100, 'sort_order' => 3, 'description' => 'Bar mit angrenzender Küche, von beiden Vereinen genutzt',
        ]);
    }

    /**
     * Passwort der Demo-Konten: DEMO_PASSWORD aus der .env, lokal ersatzweise „password“.
     * Auf einem öffentlichen Server wäre das Standardpasswort ein offenes Scheunentor.
     */
    private function demoPassword(): string
    {
        $password = (string) config('app.demo_password');
        if ($password !== '') {
            return $password;
        }
        if (app()->isProduction()) {
            throw new RuntimeException('Bitte zuerst DEMO_PASSWORD in der .env setzen – die Demo-Konten sollen online nicht das Standardpasswort „password“ haben.');
        }

        return 'password';
    }

    /**
     * @return array<string, User>
     */
    private function users(): array
    {
        // Ohne Factory (Faker), damit der Seeder auch auf dem Server läuft
        $password = Hash::make($this->demoPassword());
        $make = function (string $name, string $email, string $role, Club $club) use ($password): User {
            $user = new User;
            $user->forceFill([
                'name' => $name, 'email' => $email, 'password' => $password, 'email_verified_at' => now(),
                'role' => $role, 'club_id' => $club->id, 'is_active' => true,
            ])->save();

            return $user;
        };

        return [
            'anna' => $make('Anna Schütz', 'as@raumteiler.test', User::ROLE_ADMIN, $this->schuetzen),
            'georg' => $make('Georg Schmitz', 'gs@raumteiler.test', User::ROLE_APPROVER, $this->schuetzen),
            'miriam' => $make('Miriam Schulz', 'ms@raumteiler.test', User::ROLE_MEMBER, $this->schuetzen),
            'anton' => $make('Anton Muski', 'am@raumteiler.test', User::ROLE_ADMIN, $this->musikanten),
            'gerda' => $make('Gerda Munz', 'gm@raumteiler.test', User::ROLE_APPROVER, $this->musikanten),
            'manfred' => $make('Manfred Mukke', 'mm@raumteiler.test', User::ROLE_MEMBER, $this->musikanten),
        ];
    }

    /**
     * Regelmäßige Termine, beginnend zwei Wochen in der Vergangenheit.
     *
     * @param  array<string, User>  $u
     */
    private function series(array $u): void
    {
        $this->makeSeries('Übungsschießen', ['frequency' => 'weekly', 'interval' => 1, 'weekdays' => [2], 'occurrences' => 16],
            $this->monday->subWeeks(2)->addDays(1), '19:00', '22:00', [$this->sportraum], $u['georg'], 'confirmed', publicTitle: true);

        $this->makeSeries('Probe', ['frequency' => 'weekly', 'interval' => 1, 'weekdays' => [5], 'occurrences' => 16],
            $this->monday->subWeeks(2)->addDays(4), '18:00', '22:00', [$this->saal], $u['gerda'], 'confirmed', publicTitle: true);
    }

    /**
     * @param  array<string, User>  $u
     */
    private function singleBookings(array $u): void
    {
        $w = $this->monday;

        // Montag in einer Woche: Generalversammlung der Schützen (Sportraum und Bar, beide Vereine haben zugestimmt)
        $this->book('Generalversammlung Schützen', [$this->sportraum, $this->bar], $w->addWeek(), '18:30', '22:30', $u['georg'], 'confirmed');

        // Samstag: Vereinsfest der Musikanten im ganzen Haus
        $this->book('Vereinsfest Musikverein', [], $w->addDays(5), '10:00', '23:00', $u['gerda'], 'confirmed', wholeHouse: true, publicTitle: true);

        // Ergänzt, damit die Freigaben etwas zu tun haben:
        // Bar ist gemeinsam genutzt – die Schützen haben schon zugestimmt, die Musikanten noch nicht
        $this->book('Spieleabend Jungschützen', [$this->bar], $w->addWeek()->addDays(2), '18:00', '21:00', $u['miriam'], 'pending', approvals: [$this->schuetzen]);
        // Saal gehört den Musikanten – wartet auf deren Freigabe
        $this->book('Registerprobe Blech', [$this->saal], $w->addWeeks(2)->addDays(2), '19:00', '21:00', $u['manfred'], 'pending',
            description: 'Zusätzliche Probe für das Frühjahrskonzert.');
    }

    /**
     * Gast-Anfragen: jede Anfrage ist eine „externe“ Buchung, die bei den Genehmigern landet.
     *
     * @param  array<string, User>  $u
     */
    private function requests(array $u): void
    {
        $w = $this->monday;

        // Donnerstag: Bar extern vergeben
        $this->guest('Ellen Extern', 'elex@example.com', 'Geburtstagsfeier', [$this->bar], false, $w->addDays(3), '14:00', '19:00', 'confirmed', [
            'attendees' => 30, 'message' => 'Wir feiern den 70. Geburtstag meiner Mutter mit Kaffee und Kuchen.',
            'approved_by' => $u['gerda']->id, 'response_message' => 'Gerne! Den Schlüssel bekommst du am Vortag bei Gerda.',
        ], approvals: [$this->schuetzen, $this->musikanten]);

        // Ergänzt: eine offene Anfrage fürs ganze Haus, die beide Vereine freigeben müssen
        $this->guest('Torben Tester', 'torte@example.com', 'Hochzeitsfeier', [], true, $w->addWeeks(4)->addDays(5), '14:00', '23:59', 'pending', [
            'attendees' => 70, 'message' => 'Wir planen unsere Hochzeit und würden gerne vorher einmal vorbeikommen.',
        ]);
    }

    /**
     * Legt eine Gast-Anfrage samt externer Buchung an.
     *
     * @param  list<Room>  $rooms
     * @param  array<string, mixed>  $extra
     * @param  list<Club>  $approvals
     */
    private function guest(string $name, string $email, string $purpose, array $rooms, bool $wholeHouse, CarbonImmutable $day, string $from, string $to, string $status, array $extra = [], array $approvals = [], ?float $price = null): void
    {
        $approvedBy = $extra['approved_by'] ?? null;
        $statusReason = $extra['status_reason'] ?? null;
        unset($extra['approved_by'], $extra['status_reason']);
        $request = $this->request($name, $email, $purpose, $rooms, $wholeHouse, $day, $from, $to, $extra);
        $org = $extra['organization'] ?? null;

        $booking = Booking::query()->create([
            'booking_request_id' => $request->id,
            'title' => $purpose.($org ? " ({$org})" : ''),
            'description' => $extra['message'] ?? null,
            'starts_at' => $request->starts_at,
            'ends_at' => $request->ends_at,
            'is_whole_house' => $wholeHouse,
            'status' => $status,
            'status_reason' => $statusReason,
            'contact_name' => $name.($org ? " ({$org})" : ''),
            'contact_email' => $email,
            'contact_phone' => $extra['phone'] ?? null,
            'attendees' => $extra['attendees'] ?? null,
            'price' => $price ?? $request->price_estimate,
            'approved_by' => $status === 'confirmed' ? $approvedBy : null,
            'approved_at' => $status === 'confirmed' ? now() : null,
        ]);
        $booking->rooms()->sync($wholeHouse ? [] : collect($rooms)->pluck('id'));

        foreach ($approvals as $club) {
            $approver = User::query()->where('club_id', $club->id)->where('role', User::ROLE_APPROVER)->first();
            BookingApproval::query()->create(['booking_id' => $booking->id, 'club_id' => $club->id, 'user_id' => $approver?->id]);
        }
    }

    // ---------------------------------------------------------------- Helfer

    /**
     * @param  list<Room>  $rooms
     * @param  list<Club>  $approvals  Vereine, die zugestimmt haben
     * @param  array<string, mixed>  $extra
     */
    private function book(
        string $title, array $rooms, CarbonImmutable $day, string $from, string $to, User $creator, string $status,
        bool $wholeHouse = false, array $approvals = [], bool $publicTitle = false, ?string $reason = null,
        ?string $description = null, ?BookingSeries $series = null, array $extra = [],
    ): Booking {
        $start = $day->setTimeFromTimeString($from);
        $end = $to === '23:59' ? $day->addDay()->startOfDay() : $day->setTimeFromTimeString($to);

        $booking = Booking::query()->create([
            'series_id' => $series?->id,
            'title' => $title,
            'description' => $description,
            'is_title_public' => $publicTitle,
            'starts_at' => $start,
            'ends_at' => $end,
            'is_whole_house' => $wholeHouse,
            'status' => $status,
            'status_reason' => $reason,
            'created_by' => $creator->id,
            'approved_by' => $status === 'confirmed' ? $creator->id : null,
            'approved_at' => $status === 'confirmed' ? now() : null,
            ...$extra,
        ]);
        $booking->rooms()->sync($wholeHouse ? [] : collect($rooms)->pluck('id'));

        // Zustimmungen: angegebene Vereine, sonst bei bestätigten Buchungen alle nötigen
        $clubs = $approvals ?: ($status === 'confirmed' && ! $creator->isAdmin() ? $booking->fresh('rooms')->requiredClubIds() : []);
        foreach ($clubs as $club) {
            $clubId = $club instanceof Club ? $club->id : $club;
            $approver = User::query()->where('club_id', $clubId)->where('role', User::ROLE_APPROVER)->first();
            BookingApproval::query()->create(['booking_id' => $booking->id, 'club_id' => $clubId, 'user_id' => $approver?->id]);
        }

        if ($status === 'confirmed' && isset($approver)) {
            $booking->update(['approved_by' => $approver?->id ?? $creator->id]);
        }

        return $booking;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @param  list<Room>  $rooms
     */
    private function makeSeries(string $title, array $rule, CarbonImmutable $first, string $from, string $to, array $rooms, User $creator, string $status, bool $publicTitle = false): void
    {
        $series = BookingSeries::query()->create([
            'frequency' => $rule['frequency'],
            'interval' => $rule['interval'],
            'weekdays' => $rule['weekdays'] ?? null,
            'monthly_mode' => $rule['monthly_mode'] ?? null,
            'starts_on' => $first->toDateString(),
            'occurrences' => $rule['occurrences'],
            'start_time' => $from,
            'end_time' => $to,
            'created_by' => $creator->id,
        ]);

        $dates = app(RecurrenceService::class)->dates([...$rule, 'starts_on' => $first->toDateString()]);
        foreach ($dates as $date) {
            $this->book($title, $rooms, $date, $from, $to, $creator, $status, publicTitle: $publicTitle, series: $series);
        }
    }

    /**
     * @param  list<Room>  $rooms
     * @param  array<string, mixed>  $extra
     */
    private function request(string $name, string $email, string $purpose, array $rooms, bool $wholeHouse, CarbonImmutable $day, string $from, string $to, array $extra = []): BookingRequest
    {
        $start = $day->setTimeFromTimeString($from);
        $end = $to === '23:59' ? $day->addDay()->startOfDay() : $day->setTimeFromTimeString($to);

        $request = BookingRequest::query()->create([
            'name' => $name,
            'email' => $email,
            'purpose' => $purpose,
            'starts_at' => $start,
            'ends_at' => $end,
            'is_whole_house' => $wholeHouse,
            'price_estimate' => app(PriceCalculator::class)->estimate($start, $end, collect($rooms), $wholeHouse),
            'privacy_accepted_at' => now()->subDays(3),
            ...$extra,
        ]);
        $request->rooms()->sync($wholeHouse ? [] : collect($rooms)->pluck('id'));

        return $request;
    }
}
