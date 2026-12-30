<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Support\BookingPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('calendar/Index', [
            'rooms' => BookingPresenter::rooms(true, $request->user()),
        ]);
    }

    public function events(Request $request): JsonResponse
    {
        $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date'],
            'include_inactive' => ['boolean'],
        ]);
        $start = CarbonImmutable::parse($request->query('start'))->setTimezone(config('app.timezone'));
        $end = CarbonImmutable::parse($request->query('end'))->setTimezone(config('app.timezone'));
        abort_if($end->lessThanOrEqualTo($start) || $start->diffInDays($end) > 400, 422);

        $user = $request->user();

        $events = Booking::query()
            ->when(! $request->boolean('include_inactive'), fn ($q) => $q->where(fn ($w) => $w
                ->blocking()
                // Genehmiger/Admins sehen zusätzlich offene Gast-Anfragen
                ->when($user->canApprove(), fn ($x) => $x->orWhere(fn ($e) => $e->externalPending()))))
            ->overlapping($start, $end)
            ->with(['rooms:id,club_id,name,color', 'approvals.club', 'approvals.user:id,name', 'creator:id,name,club_id', 'creator.club', 'series', 'request'])
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Booking $b) => BookingPresenter::member($b, $user));

        return response()->json($events);
    }
}
