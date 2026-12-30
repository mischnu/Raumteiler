<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    public function view(User $user, Booking $booking): bool
    {
        return true;
    }

    /**
     * Admins dürfen alles. Mitglieder eigene, aktive, zukünftige Buchungen.
     * Genehmiger zusätzlich alle aktiven, zukünftigen Buchungen, denen ihr Verein zustimmen muss.
     */
    public function update(User $user, Booking $booking): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $booking->isActive() || ! $booking->ends_at->isFuture()) {
            return false;
        }

        if ($booking->created_by === $user->id) {
            return true;
        }

        return $user->isApprover() && $this->concernsClubOf($user, $booking);
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return $this->update($user, $booking);
    }

    /** Zustimmen: Admin immer (als Admin), sonst nur für den eigenen Verein. */
    public function approve(User $user, Booking $booking): bool
    {
        return $user->isAdmin() ? $booking->isPending() : $this->approveForClub($user, $booking);
    }

    /**
     * Zustimmung für den eigenen Verein: Genehmiger und Admins mit Verein,
     * wenn ihr Verein betroffen ist und noch nicht zugestimmt hat.
     */
    public function approveForClub(User $user, Booking $booking): bool
    {
        return $booking->isPending()
            && $user->club_id !== null
            && ($user->isApprover() || $user->isAdmin())
            && $this->concernsClubOf($user, $booking)
            && ! in_array($user->club_id, $booking->approvedClubIds(), true);
    }

    /** Ablehnen: jeder Verein, dessen Zustimmung nötig ist, kann ablehnen. */
    public function reject(User $user, Booking $booking): bool
    {
        if (! $booking->isPending()) {
            return false;
        }

        return $user->isAdmin() || ($user->isApprover() && $this->concernsClubOf($user, $booking));
    }

    private function concernsClubOf(User $user, Booking $booking): bool
    {
        return in_array($user->club_id, $booking->requiredClubIds(), true);
    }
}
