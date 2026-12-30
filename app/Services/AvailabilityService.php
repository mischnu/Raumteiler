<?php

namespace App\Services;

use App\Models\Booking;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class AvailabilityService
{
    /**
     * Liefert blockierende Buchungen, die mit dem Zeitraum und den Räumen kollidieren.
     *
     * @param  array<int>  $roomIds
     * @param  array<int>  $ignoreIds
     * @return Collection<int, Booking>
     */
    public function conflicts(CarbonInterface $start, CarbonInterface $end, array $roomIds, bool $wholeHouse, array $ignoreIds = []): Collection
    {
        return Booking::query()
            ->blocking()
            ->overlapping($start, $end)
            ->affectingRooms($roomIds, $wholeHouse)
            ->when($ignoreIds, fn ($q) => $q->whereNotIn('id', $ignoreIds))
            ->with('rooms:id,club_id,name')
            ->orderBy('starts_at')
            ->get();
    }
}
