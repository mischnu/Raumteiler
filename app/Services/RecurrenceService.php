<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Berechnet die Einzeltermine einer wiederkehrenden Belegung.
 */
class RecurrenceService
{
    public const MAX_OCCURRENCES = 400;

    /**
     * @param  array{frequency:string, interval:int, weekdays?:array<int>|null, monthly_mode?:string|null, starts_on:string, ends_on?:string|null, occurrences?:int|null}  $rule
     * @return list<CarbonImmutable> Liste der Termin-Daten (00:00 Uhr)
     */
    public function dates(array $rule, ?CarbonImmutable $hardLimit = null): array
    {
        $start = CarbonImmutable::parse($rule['starts_on'])->startOfDay();
        $interval = max(1, (int) ($rule['interval'] ?? 1));
        $until = ! empty($rule['ends_on']) ? CarbonImmutable::parse($rule['ends_on'])->endOfDay() : null;
        $count = ! empty($rule['occurrences']) ? (int) $rule['occurrences'] : null;
        $hardLimit ??= $start->addYears(2);

        if ($until === null || $until->greaterThan($hardLimit)) {
            $until = $hardLimit;
        }

        $max = min($count ?? self::MAX_OCCURRENCES, self::MAX_OCCURRENCES);
        $result = [];

        $push = function (CarbonImmutable $date) use (&$result, $start, $until, $max): bool {
            if ($date->lessThan($start)) {
                return true;
            }
            if ($date->greaterThan($until) || count($result) >= $max) {
                return false;
            }
            $result[] = $date;

            return true;
        };

        switch ($rule['frequency']) {
            case 'daily':
                for ($d = $start; $push($d); $d = $d->addDays($interval));
                break;

            case 'weekly':
                $weekdays = collect($rule['weekdays'] ?? [])->map(fn ($d) => (int) $d)->filter(fn ($d) => $d >= 1 && $d <= 7)->unique()->sort()->values();
                if ($weekdays->isEmpty()) {
                    $weekdays = collect([$start->dayOfWeekIso]);
                }
                $weekStart = $start->startOfWeek(CarbonImmutable::MONDAY);
                for ($w = $weekStart; ; $w = $w->addWeeks($interval)) {
                    foreach ($weekdays as $day) {
                        if (! $push($w->addDays($day - 1))) {
                            break 3;
                        }
                    }
                }
                break;

            case 'monthly':
                $mode = $rule['monthly_mode'] ?? 'day_of_month';
                $dayOfMonth = $start->day;
                $weekday = $start->dayOfWeekIso;
                $nth = (int) ceil($start->day / 7);
                $isLast = $start->addWeek()->month !== $start->month;

                for ($i = 0; $i < self::MAX_OCCURRENCES * 2; $i++) {
                    $month = $start->startOfMonth()->addMonthsNoOverflow($i * $interval);
                    if ($mode === 'nth_weekday') {
                        $date = $this->nthWeekdayOfMonth($month, $weekday, $isLast && $nth >= 4 ? -1 : $nth);
                    } else {
                        $date = $dayOfMonth <= $month->daysInMonth ? $month->setDay($dayOfMonth) : null;
                    }
                    if ($date === null) {
                        continue;
                    }
                    if (! $push($date)) {
                        break;
                    }
                }
                break;
        }

        return $result;
    }

    private function nthWeekdayOfMonth(CarbonImmutable $month, int $isoWeekday, int $nth): ?CarbonImmutable
    {
        if ($nth === -1) {
            $d = $month->endOfMonth()->startOfDay();
            while ($d->dayOfWeekIso !== $isoWeekday) {
                $d = $d->subDay();
            }

            return $d;
        }

        $d = $month->startOfMonth();
        while ($d->dayOfWeekIso !== $isoWeekday) {
            $d = $d->addDay();
        }
        $d = $d->addWeeks($nth - 1);

        return $d->month === $month->month ? $d : null;
    }
}
