<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\HolidayService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HolidayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function between(string $from, string $to): array
    {
        return app(HolidayService::class)->between(CarbonImmutable::parse($from), CarbonImmutable::parse($to));
    }

    private function names(array $items, string $type = 'public'): array
    {
        return collect($items)->where('type', $type)->pluck('name')->values()->all();
    }

    public function test_openholidays_with_school_holidays_for_bavaria(): void
    {
        Setting::put(['holiday_source' => 'openholidays', 'holiday_region' => 'DE-BY', 'holiday_school' => '1']);
        Http::fake([
            'openholidaysapi.org/PublicHolidays*' => Http::response([
                ['startDate' => '2026-08-08', 'endDate' => '2026-08-08', 'name' => [['language' => 'DE', 'text' => 'Friedensfest']], 'nationwide' => false, 'subdivisions' => [['code' => 'DE-BY-AU']]],
                ['startDate' => '2026-08-15', 'endDate' => '2026-08-15', 'name' => [['language' => 'DE', 'text' => 'Mariä Himmelfahrt']], 'nationwide' => false, 'subdivisions' => [['code' => 'DE-SL'], ['code' => 'DE-BY']]],
                ['startDate' => '2026-10-03', 'endDate' => '2026-10-03', 'name' => [['language' => 'DE', 'text' => 'Tag der Deutschen Einheit']], 'nationwide' => true],
            ]),
            'openholidaysapi.org/SchoolHolidays*' => Http::response([
                ['startDate' => '2026-08-03', 'endDate' => '2026-09-14', 'name' => [['language' => 'DE', 'text' => 'Sommerferien']], 'subdivisions' => [['code' => 'DE-BY']]],
            ]),
        ]);

        $items = $this->between('2026-08-01', '2026-10-31');

        $this->assertSame(['Mariä Himmelfahrt', 'Tag der Deutschen Einheit'], $this->names($items));
        $this->assertSame(['Sommerferien'], $this->names($items, 'school'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'subdivisionCode=DE-BY'));
    }

    public function test_results_are_cached_per_year(): void
    {
        Setting::put(['holiday_source' => 'openholidays', 'holiday_school' => '0']);
        Http::fake(['openholidaysapi.org/*' => Http::response([])]);

        $this->between('2026-01-01', '2026-03-01');
        $this->between('2026-04-01', '2026-06-01');

        Http::assertSentCount(1);
    }

    public function test_feiertage_api_skips_local_and_school_only_days_in_bavaria(): void
    {
        Setting::put(['holiday_source' => 'feiertage_api', 'holiday_region' => 'DE-BY']);
        Http::fake(['feiertage-api.de/*' => Http::response([
            'Augsburger Friedensfest' => ['datum' => '2026-08-08', 'hinweis' => 'nur Stadtgebiet Augsburg'],
            'Mariä Himmelfahrt' => ['datum' => '2026-08-15', 'hinweis' => ''],
            'Buß- und Bettag' => ['datum' => '2026-11-18', 'hinweis' => 'schulfrei'],
            'Allerheiligen' => ['datum' => '2026-11-01', 'hinweis' => ''],
        ])]);

        $this->assertSame(['Mariä Himmelfahrt', 'Allerheiligen'], $this->names($this->between('2026-08-01', '2026-12-31')));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'nur_land=BY'));
    }

    public function test_falls_back_to_offline_calculation_when_source_is_down(): void
    {
        Setting::put(['holiday_source' => 'openholidays', 'holiday_region' => 'DE-BY', 'holiday_school' => '1']);
        Http::fake(['*' => Http::response('Service Unavailable', 503)]);

        $names = $this->names($this->between('2026-01-01', '2026-12-31'));

        $this->assertContains('Neujahr', $names);
        $this->assertContains('Fronleichnam', $names);
        $this->assertContains('Mariä Himmelfahrt', $names);
        $this->assertNotContains('Silvester', $names);
        $this->assertNotContains('Pfingstsonntag', $names);
    }

    public function test_offline_calculation_respects_federal_state(): void
    {
        $service = app(HolidayService::class);

        $this->assertContains('Reformationstag', collect($service->offline('DE-SN', 2026))->pluck('name'));
        $this->assertNotContains('Fronleichnam', collect($service->offline('DE-NI', 2026))->pluck('name'));
        $this->assertCount(13, $service->offline('DE-BY', 2026));
    }

    public function test_source_off_returns_nothing_and_endpoint_is_public(): void
    {
        Setting::put(['holiday_source' => 'off']);
        $this->getJson(route('public.holidays', ['start' => '2026-01-01', 'end' => '2026-02-01']))->assertOk()->assertExactJson([]);

        Setting::put(['holiday_source' => 'offline', 'holiday_region' => 'DE-BY']);
        $this->getJson(route('public.holidays', ['start' => '2026-01-01', 'end' => '2026-02-01']))
            ->assertOk()
            ->assertJsonPath('0.name', 'Neujahr')
            ->assertJsonPath('1.date', '2026-01-06');
    }

    public function test_admin_configures_holiday_source(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $base = ['house_name' => 'Heim', 'request_retention_days' => 180, 'max_booking_days_ahead' => 730, 'whole_house_color' => '#7c3aed'];

        $this->actingAs($admin)->put(route('admin.settings.update'), $base + ['holiday_source' => 'feiertage_api', 'holiday_region' => 'DE-NW', 'holiday_school' => false])
            ->assertSessionHasNoErrors();
        $this->assertSame('feiertage_api', Setting::get('holiday_source'));
        $this->assertSame('DE-NW', Setting::get('holiday_region'));
        $this->assertSame('0', Setting::get('holiday_school'));

        $this->actingAs($admin)->put(route('admin.settings.update'), $base + ['holiday_source' => 'google', 'holiday_region' => 'DE-XX'])
            ->assertSessionHasErrors(['holiday_source', 'holiday_region']);
    }
}
