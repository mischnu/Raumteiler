<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Support\Approvals;
use App\Support\BookingPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $upcoming = Booking::query()
            ->blocking()
            ->where('ends_at', '>=', now())
            ->with(['rooms', 'approvals.club', 'approvals.user:id,name', 'creator:id,name,club_id', 'creator.club', 'series'])
            ->orderBy('starts_at')
            ->limit(8)
            ->get()
            ->map(fn (Booking $b) => BookingPresenter::member($b, $user));

        $mine = Booking::query()
            ->where('created_by', $user->id)
            ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED, Booking::STATUS_REJECTED])
            ->where('ends_at', '>=', now())
            ->with(['rooms', 'approvals.club', 'approvals.user:id,name', 'creator:id,name,club_id', 'creator.club', 'series'])
            ->orderBy('starts_at')
            ->limit(8)
            ->get()
            ->map(fn (Booking $b) => BookingPresenter::member($b, $user));

        // The same bookings as in the linked list
        $myActive = Booking::query()->blocking()->where('created_by', $user->id)->where('ends_at', '>=', now()->startOfDay());

        return Inertia::render('Dashboard', [
            'stats' => [
                'today' => Booking::query()->blocking()->overlapping(now()->startOfDay(), now()->endOfDay())->count(),
                'week' => Booking::query()->blocking()->overlapping(now()->startOfWeek(), now()->endOfWeek())->count(),
                'pendingApprovals' => $user->canApprove() ? ($pendingForMe = Approvals::pendingFor($user))->count() : null,
                'externalPending' => $user->canApprove() ? $pendingForMe->filter(fn (Booking $b) => $b->isExternal())->count() : null,
                'myBookings' => (clone $myActive)->count(),
                'myPending' => (clone $myActive)->where('status', Booking::STATUS_PENDING)->count(),
            ],
            'upcoming' => $upcoming,
            'mine' => $mine,
        ]);
    }
}
