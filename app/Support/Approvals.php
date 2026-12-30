<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Club;
use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Collection;

class Approvals
{
    /** With a single club there is no difference between approving for "my club" and "for all clubs". */
    public static function severalClubs(): bool
    {
        return count(Club::allIds()) > 1;
    }

    /**
     * Does $user act as an admin for all clubs? Admins with a club have to ask for it explicitly –
     * except when there is only one club. Bookings could get stuck otherwise, e.g. when the second
     * club was deleted after the first one had already approved.
     */
    public static function actsForAllClubs(User $user, bool $asAdmin): bool
    {
        return $user->isAdmin() && ($asAdmin || $user->club_id === null || ! self::severalClubs());
    }

    /**
     * Vorgemerkte Buchungen, die $user (noch) freigeben kann.
     *
     * @return Collection<int, Booking>
     */
    public static function pendingFor(User $user): Collection
    {
        if (! $user->canApprove()) {
            return collect();
        }

        return Booking::query()
            ->where('status', Booking::STATUS_PENDING)
            ->with(['rooms:id,club_id,name,color', 'approvals.club', 'approvals.user:id,name', 'creator:id,name,club_id', 'creator.club', 'series', 'request'])
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (Booking $b) => $user->can('approve', $b))
            ->values();
    }

    /**
     * Vereine, die bei einer Belegung dieser Räume zustimmen müssen.
     *
     * @param  iterable<Room>  $rooms
     * @return list<int>
     */
    public static function clubsForRooms(iterable $rooms, bool $wholeHouse): array
    {
        if ($wholeHouse) {
            return Club::allIds();
        }
        $ids = [];
        foreach ($rooms as $room) {
            if ($room->club_id === null) {
                return Club::allIds();
            }
            $ids[] = (int) $room->club_id;
        }

        return array_values(array_unique($ids));
    }

    /**
     * Empfänger für „Freigabe nötig“: Genehmiger der fehlenden Vereine.
     * Admins werden informiert, wenn ein Verein keinen aktiven Genehmiger hat.
     * Demo-Benutzer zählen nicht, sie bekommen keine Mails.
     *
     * @param  list<int>  $clubIds
     * @return Collection<int, User>
     */
    public static function recipientsFor(array $clubIds): Collection
    {
        $approvers = User::query()
            ->whereIn('role', [User::ROLE_APPROVER, User::ROLE_ADMIN])
            ->where('is_active', true)
            ->where('is_demo', false)
            ->whereIn('club_id', $clubIds)
            ->get();

        $uncovered = array_diff($clubIds, $approvers->pluck('club_id')->all());

        if ($clubIds === [] || $uncovered !== []) {
            $approvers = $approvers->merge(User::admins());
        }

        return $approvers->unique('id')->values();
    }
}
