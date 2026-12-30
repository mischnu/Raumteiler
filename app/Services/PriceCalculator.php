<?php

namespace App\Services;

use App\Models\Room;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Berechnet einen Richtpreis aus Stunden- und Tagessätzen.
 * Pro Raum wird der günstigere Tarif gewählt (Stunden vs. angefangene Tage).
 */
class PriceCalculator
{
    /**
     * @param  Collection<int, Room>  $rooms
     */
    public function estimate(CarbonInterface $start, CarbonInterface $end, Collection $rooms, bool $wholeHouse): ?float
    {
        $minutes = max(0, $start->diffInMinutes($end));
        if ($minutes === 0) {
            return null;
        }
        $hours = $minutes / 60;
        $days = (int) ceil($hours / 24);

        if ($wholeHouse) {
            $hourly = Setting::get('whole_house_price_per_hour');
            $daily = Setting::get('whole_house_price_per_day');
            if ($hourly !== '' || $daily !== '') {
                return $this->cheapest($hours, $days, $hourly !== '' ? (float) $hourly : null, $daily !== '' ? (float) $daily : null);
            }
            $rooms = Room::query()->active()->get();
        }

        $total = null;
        foreach ($rooms as $room) {
            $price = $this->cheapest(
                $hours,
                $days,
                $room->price_per_hour !== null ? (float) $room->price_per_hour : null,
                $room->price_per_day !== null ? (float) $room->price_per_day : null,
            );
            if ($price !== null) {
                $total = ($total ?? 0) + $price;
            }
        }

        return $total !== null ? round($total, 2) : null;
    }

    private function cheapest(float $hours, int $days, ?float $hourly, ?float $daily): ?float
    {
        $options = array_filter([
            $hourly !== null ? $hours * $hourly : null,
            $daily !== null ? $days * $daily : null,
        ], fn ($v) => $v !== null);

        return $options ? min($options) : null;
    }
}
