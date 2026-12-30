<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\BookingRequest;
use App\Models\User;
use Carbon\CarbonInterface;

trait Concerns
{
    protected function period(CarbonInterface $start, CarbonInterface $end): string
    {
        if ($start->isSameDay($end)) {
            return $start->translatedFormat('l, d.m.Y').', '.$start->format('H:i').' – '.$end->format('H:i').' Uhr';
        }

        return $start->translatedFormat('D, d.m.Y H:i').' – '.$end->translatedFormat('D, d.m.Y H:i').' Uhr';
    }

    protected function roomsLabel(Booking|BookingRequest $item): string
    {
        return $item->is_whole_house ? 'Ganzes Vereinsheim' : $item->rooms->pluck('name')->join(', ');
    }

    protected function money(string|float|int|null $value): string
    {
        return $value === null || $value === '' ? '' : number_format((float) $value, 2, ',', '.').' €';
    }

    /** Vorname bei Benutzern, „zusammen“ bei Sammeladressen. */
    protected function firstName(object $notifiable): string
    {
        return $notifiable instanceof User ? (string) str($notifiable->name)->before(' ') : 'zusammen';
    }

    /** @return array<string, string> */
    protected function bookingValues(Booking $b, int $more): array
    {
        return [
            'titel' => $b->title,
            'zeitraum' => $this->period($b->starts_at, $b->ends_at),
            'raeume' => $this->roomsLabel($b),
            'weitere_termine' => $more > 0 ? (string) $more : '',
        ];
    }

    /** @return array<string, string> */
    protected function requestValues(BookingRequest $r): array
    {
        return [
            'name' => $r->name,
            'anlass' => $r->purpose,
            'zeitraum' => $this->period($r->starts_at, $r->ends_at),
            'raeume' => $this->roomsLabel($r),
        ];
    }
}
