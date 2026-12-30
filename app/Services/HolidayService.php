<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;
use Yasumi\Holiday;
use Yasumi\Yasumi;

/**
 * Feiertage und Schulferien für den Kalender.
 *
 * Quellen (Einstellungen → Feiertage):
 *  - openholidays  OpenHolidays API (openholidaysapi.org), inkl. Schulferien
 *  - feiertage_api feiertage-api.de
 *  - offline       lokale Berechnung (Yasumi), ohne Verbindung nach außen
 *  - off           keine Anzeige
 *
 * Abgerufen wird serverseitig und pro Jahr zwischengespeichert; die Browser der
 * Besucher kontaktieren keinen fremden Dienst. Fällt eine Online-Quelle aus,
 * wird auf die Offline-Berechnung zurückgegriffen.
 */
class HolidayService
{
    public const SOURCES = [
        'openholidays' => 'OpenHolidays API (mit Schulferien)',
        'feiertage_api' => 'feiertage-api.de',
        'offline' => 'Offline-Berechnung (ohne Internet)',
        'off' => 'Keine Feiertage anzeigen',
    ];

    /** ISO 3166-2 → Yasumi-Provider */
    public const REGIONS = [
        'DE-BW' => ['Baden-Württemberg', 'BadenWurttemberg'],
        'DE-BY' => ['Bayern', 'Bavaria'],
        'DE-BE' => ['Berlin', 'Berlin'],
        'DE-BB' => ['Brandenburg', 'Brandenburg'],
        'DE-HB' => ['Bremen', 'Bremen'],
        'DE-HH' => ['Hamburg', 'Hamburg'],
        'DE-HE' => ['Hessen', 'Hesse'],
        'DE-MV' => ['Mecklenburg-Vorpommern', 'MecklenburgWesternPomerania'],
        'DE-NI' => ['Niedersachsen', 'LowerSaxony'],
        'DE-NW' => ['Nordrhein-Westfalen', 'NorthRhineWestphalia'],
        'DE-RP' => ['Rheinland-Pfalz', 'RhinelandPalatinate'],
        'DE-SL' => ['Saarland', 'Saarland'],
        'DE-SN' => ['Sachsen', 'Saxony'],
        'DE-ST' => ['Sachsen-Anhalt', 'SaxonyAnhalt'],
        'DE-SH' => ['Schleswig-Holstein', 'SchleswigHolstein'],
        'DE-TH' => ['Thüringen', 'Thuringia'],
    ];

    private const TIMEOUT = 6;

    /**
     * @return list<array{date: string, end: string, name: string, type: 'public'|'school'}>
     */
    public function between(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $source = Setting::get('holiday_source', 'openholidays');
        if ($source === 'off') {
            return [];
        }
        $region = array_key_exists((string) Setting::get('holiday_region'), self::REGIONS) ? Setting::get('holiday_region') : 'DE-BY';
        $school = $source === 'openholidays' && Setting::get('holiday_school') === '1';

        $items = [];
        for ($year = $start->year; $year <= $end->year; $year++) {
            array_push($items, ...$this->year($source, $region, $year, $school));
        }

        // Nur Einträge, die den Zeitraum berühren (end ist inklusiv); jahresübergreifende Ferien nur einmal
        return collect($items)
            ->filter(fn ($i) => $i['end'] >= $start->toDateString() && $i['date'] < $end->toDateString())
            ->unique(fn ($i) => $i['type'].$i['date'].$i['end'].$i['name'])
            ->values()
            ->all();
    }

    /**
     * @return list<array{date: string, end: string, name: string, type: 'public'|'school'}>
     */
    public function year(string $source, string $region, int $year, bool $school = false): array
    {
        $key = "holidays:{$source}:{$region}:{$year}:".($school ? 'school' : 'public');

        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $items = match ($source) {
                'openholidays' => $this->fromOpenHolidays($region, $year, $school),
                'feiertage_api' => $this->fromFeiertageApi($region, $year),
                default => $this->offline($region, $year),
            };
            Cache::put($key, $items, now()->addDays(30));
        } catch (Throwable $e) {
            Log::warning("Feiertage von {$source} nicht abrufbar, nutze Offline-Berechnung: ".$e->getMessage());
            $items = $this->offline($region, $year);
            Cache::put($key, $items, now()->addHours(6));
        }

        return $items;
    }

    /**
     * @return list<array{date: string, end: string, name: string, type: 'public'|'school'}>
     */
    private function fromOpenHolidays(string $region, int $year, bool $school): array
    {
        $query = [
            'countryIsoCode' => 'DE',
            'subdivisionCode' => $region,
            'languageIsoCode' => 'DE',
            'validFrom' => "{$year}-01-01",
            'validTo' => "{$year}-12-31",
        ];
        $name = fn (array $i) => collect($i['name'] ?? [])->firstWhere('language', 'DE')['text'] ?? ($i['name'][0]['text'] ?? '');

        $public = $this->http()->get('https://openholidaysapi.org/PublicHolidays', $query)->throw()->json();
        $items = collect($public)
            // landesweit gültig; regionale Feiertage wie das Augsburger Friedensfest (DE-BY-AU) nicht
            ->filter(fn (array $i) => ($i['nationwide'] ?? false) || collect($i['subdivisions'] ?? [])->contains('code', $region))
            ->map(fn (array $i) => ['date' => $i['startDate'], 'end' => $i['endDate'], 'name' => $name($i), 'type' => 'public']);

        if ($school) {
            $schoolItems = $this->http()->get('https://openholidaysapi.org/SchoolHolidays', $query)->throw()->json();
            $items = $items->merge(collect($schoolItems)->map(fn (array $i) => [
                'date' => $i['startDate'], 'end' => $i['endDate'], 'name' => $name($i), 'type' => 'school',
            ]));
        }

        return $items->values()->all();
    }

    /**
     * @return list<array{date: string, end: string, name: string, type: 'public'|'school'}>
     */
    private function fromFeiertageApi(string $region, int $year): array
    {
        $land = substr($region, 3);
        $data = $this->http()->get('https://feiertage-api.de/api/', ['jahr' => $year, 'nur_land' => $land])->throw()->json();

        return collect($data)
            ->reject(fn (array $i, string $name) => str_contains($name, 'Friedensfest') // nur Stadt Augsburg
                || ($land === 'BY' && str_contains($name, 'Buß- und Bettag'))) // in Bayern nur schulfrei
            ->map(fn (array $i, string $name) => ['date' => $i['datum'], 'end' => $i['datum'], 'name' => $name, 'type' => 'public'])
            ->sortBy('date')
            ->values()
            ->all();
    }

    /**
     * @return list<array{date: string, end: string, name: string, type: 'public'|'school'}>
     */
    public function offline(string $region, int $year): array
    {
        $provider = 'Germany/'.(self::REGIONS[$region][1] ?? 'Bavaria');

        return collect(Yasumi::create($provider, $year, 'de_DE')->getHolidays())
            ->filter(fn (Holiday $h) => $h->getType() === Holiday::TYPE_OFFICIAL
                // Mariä Himmelfahrt gilt in Bayern (überwiegend katholische Gemeinden) und im Saarland
                || ($h->getKey() === 'assumptionOfMary' && in_array($region, ['DE-BY', 'DE-SL'], true)))
            ->map(fn (Holiday $h) => ['date' => $h->format('Y-m-d'), 'end' => $h->format('Y-m-d'), 'name' => $h->getName(), 'type' => 'public'])
            ->sortBy('date')
            ->values()
            ->all();
    }

    private function http()
    {
        return Http::timeout(self::TIMEOUT)->acceptJson()->withUserAgent(config('app.name').' (Vereinsheim-Kalender)');
    }
}
