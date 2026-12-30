<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\BookingService;
use App\Support\Approvals;
use App\Support\BookingPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ApprovalController extends Controller
{
    public function __construct(private BookingService $service) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        // Serien werden gruppiert angezeigt.
        $groups = Approvals::pendingFor($user)
            ->groupBy(fn (Booking $b) => $b->series_id ? 'series-'.$b->series_id : 'single-'.$b->id)
            ->map(function ($items) use ($user) {
                $first = $items->first();

                return [
                    'key' => $first->series_id ? 'series-'.$first->series_id : 'single-'.$first->id,
                    'external' => $first->isExternal(),
                    'booking' => BookingPresenter::member($first, $user),
                    'count' => $items->count(),
                    'last_start' => $items->last()->starts_at->toIso8601String(),
                    'request' => $first->request ? [
                        'id' => $first->request->id,
                        'name' => $first->request->name,
                        'organization' => $first->request->organization,
                        'purpose' => $first->request->purpose,
                    ] : null,
                ];
            })
            // Mitglieder haben Vorrang: zuerst ihre Buchungen, dann Gast-Anfragen (jeweils nach Datum)
            ->sortBy(fn (array $g) => $g['external'] ? 1 : 0)
            ->values();

        return Inertia::render('approvals/Index', [
            'groups' => $groups,
            'club' => $user->club?->name,
            'isAdmin' => $user->isAdmin(),
        ]);
    }

    public function approve(Request $request, Booking $booking): RedirectResponse
    {
        $validated = $request->validate([
            'scope' => ['nullable', Rule::in(['single', 'following'])],
            'as_admin' => ['boolean'],
            'guest_message' => ['nullable', 'string', 'max:2000'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);
        $user = $request->user();
        $targets = $this->targets($booking, $validated['scope'] ?? 'single');
        $asAdmin = Approvals::actsForAllClubs($user, $request->boolean('as_admin'));

        $allowed = $targets->contains(fn (Booking $b) => $asAdmin ? $user->can('approve', $b) : $user->can('approveForClub', $b));
        if (! $allowed) {
            abort_unless($user->isAdmin(), 403);
            // Admin mit Verein, dessen Verein hier nicht (mehr) zustimmen muss
            throw ValidationException::withMessages([
                'approve' => 'Dein Verein muss dieser Buchung nicht zustimmen oder hat bereits zugestimmt. Setze den Haken „Als Admin für alle Vereine freigeben“, um sie komplett freizugeben.',
            ]);
        }

        $result = $this->service->approve(
            $targets,
            $user,
            $asAdmin,
            $validated['guest_message'] ?? null,
            isset($validated['price']) ? (float) $validated['price'] : null,
        );

        $message = match (true) {
            $result['confirmed'] === $result['approved'] => ($result['approved'] > 1 ? "{$result['approved']} Termine freigegeben." : 'Belegung freigegeben.')
                .($booking->isExternal() ? ' Der Gast wurde per E-Mail informiert.' : ''),
            $result['confirmed'] === 0 => 'Zustimmung deines Vereins gespeichert. Es fehlen noch Zustimmungen anderer Vereine.',
            default => "Zustimmung gespeichert – {$result['confirmed']} Termin(e) sind damit vollständig freigegeben.",
        };

        return back()->with('success', $message);
    }

    public function reject(Request $request, Booking $booking): RedirectResponse
    {
        $validated = $request->validate([
            'scope' => ['nullable', Rule::in(['single', 'following'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $targets = $this->targets($booking, $validated['scope'] ?? 'single');
        abort_unless($targets->contains(fn (Booking $b) => $request->user()->can('reject', $b)), 403);

        $this->service->reject($targets, $request->user(), $validated['reason'] ?? null);

        return back()->with('success', 'Belegung abgelehnt.');
    }

    private function targets(Booking $booking, string $scope)
    {
        return BookingController::scopeTargets($booking, $scope)
            ->load(['rooms:id,club_id,name', 'approvals']);
    }
}
