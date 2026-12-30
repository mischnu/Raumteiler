<?php

namespace Tests\Unit;

use App\Services\RecurrenceService;
use PHPUnit\Framework\TestCase;

class RecurrenceServiceTest extends TestCase
{
    private function dates(array $rule): array
    {
        return array_map(fn ($d) => $d->toDateString(), (new RecurrenceService)->dates($rule));
    }

    public function test_weekly_every_two_weeks_on_multiple_days(): void
    {
        // 2026-11-02 ist ein Montag
        $dates = $this->dates(['frequency' => 'weekly', 'interval' => 2, 'weekdays' => [1, 3], 'starts_on' => '2026-11-02', 'occurrences' => 5]);

        $this->assertSame(['2026-11-02', '2026-11-04', '2026-11-16', '2026-11-18', '2026-11-30'], $dates);
    }

    public function test_weekly_skips_days_before_start(): void
    {
        // Start am Mittwoch, Montag derselben Woche wird übersprungen
        $dates = $this->dates(['frequency' => 'weekly', 'interval' => 1, 'weekdays' => [1, 3], 'starts_on' => '2026-11-04', 'occurrences' => 3]);

        $this->assertSame(['2026-11-04', '2026-11-09', '2026-11-11'], $dates);
    }

    public function test_daily_until_date(): void
    {
        $dates = $this->dates(['frequency' => 'daily', 'interval' => 3, 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-10']);

        $this->assertSame(['2026-11-01', '2026-11-04', '2026-11-07', '2026-11-10'], $dates);
    }

    public function test_monthly_day_of_month_skips_short_months(): void
    {
        $dates = $this->dates(['frequency' => 'monthly', 'interval' => 1, 'monthly_mode' => 'day_of_month', 'starts_on' => '2027-01-31', 'occurrences' => 3]);

        $this->assertSame(['2027-01-31', '2027-03-31', '2027-05-31'], $dates);
    }

    public function test_monthly_nth_weekday(): void
    {
        // 2026-11-10 ist der 2. Dienstag im November
        $dates = $this->dates(['frequency' => 'monthly', 'interval' => 1, 'monthly_mode' => 'nth_weekday', 'starts_on' => '2026-11-10', 'occurrences' => 3]);

        $this->assertSame(['2026-11-10', '2026-12-08', '2027-01-12'], $dates);
    }

    public function test_monthly_last_weekday(): void
    {
        // 2026-11-24 ist der letzte Dienstag im November
        $dates = $this->dates(['frequency' => 'monthly', 'interval' => 1, 'monthly_mode' => 'nth_weekday', 'starts_on' => '2026-11-24', 'occurrences' => 3]);

        $this->assertSame(['2026-11-24', '2026-12-29', '2027-01-26'], $dates);
    }

    public function test_occurrences_are_capped(): void
    {
        $dates = $this->dates(['frequency' => 'daily', 'interval' => 1, 'starts_on' => '2026-11-01', 'occurrences' => 5000]);

        $this->assertLessThanOrEqual(RecurrenceService::MAX_OCCURRENCES, count($dates));
    }
}
