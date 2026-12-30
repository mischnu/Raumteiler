<?php

namespace App\Http\Controllers;

use App\Http\Requests\BookingFormRequest;
use App\Models\Booking;
use App\Services\BookingService;
use App\Support\BookingPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BookingController extends Controller
{
    public function __construct(private BookingService $service) {}

    /**
     * Listenansicht mit Filtern.
     */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'room' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['active', 'pending', 'confirmed', 'rejected', 'cancelled', 'all'])],
            'q' => ['nullable', 'string', 'max:100'],
            'mine' => ['nullable', 'boolean'],
        ]);

        $from = isset($filters['from']) ? CarbonImmutable::parse($filters['from'])->startOfDay() : now()->startOfDay();
        $to = isset($filters['to']) ? CarbonImmutable::parse($filters['to'])->endOfDay() : null;
        $status = $filters['status'] ?? 'active';
        $user = $request->user();

        $bookings = Booking::query()
            ->with(['rooms:id,club_id,name,color', 'approvals.club', 'approvals.user:id,name', 'creator:id,name,club_id', 'creator.club', 'series'])
            ->where('ends_at', '>=', $from)
            ->when($to, fn ($q) => $q->where('starts_at', '<=', $to))
            ->when($status === 'active', fn ($q) => $q->blocking())
            ->when(! in_array($status, ['active', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['room'] ?? null, fn ($q, $room) => $q->affectingRooms([(int) $room], false))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('title', 'like', '%'.$term.'%')
                ->orWhere('contact_name', 'like', '%'.$term.'%')))
            ->when($request->boolean('mine'), fn ($q) => $q->where('created_by', $user->id))
            ->orderBy('starts_at')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Booking $b) => BookingPresenter::member($b, $user));

        return Inertia::render('bookings/Index', [
            'bookings' => $bookings,
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to?->toDateString(),
                'room' => $filters['room'] ?? null,
                'status' => $status,
                'q' => $filters['q'] ?? '',
                'mine' => $request->boolean('mine'),
            ],
            'rooms' => BookingPresenter::rooms(false),
        ]);
    }

    public function create(Request $request): Response
    {
        $rooms = BookingPresenter::rooms(true, $request->user());

        return Inertia::render('bookings/Form', [
            'rooms' => $rooms,
            'booking' => null,
            // Vorauswahl nur für Räume, die dieses Mitglied buchen darf
            'prefill' => $request->only(['start_date', 'start_time', 'end_date', 'end_time'])
                + ($rooms->where('bookable', true)->contains('id', (int) $request->query('room')) ? ['room' => $request->query('room')] : []),
        ]);
    }

    public function store(BookingFormRequest $request): RedirectResponse
    {
        // Admins mit Verein legen standardmäßig nur für ihren Verein freigegeben an; mit Haken für alle.
        $result = $this->service->create($request->bookingData(), $request->user(), asAdmin: $request->boolean('as_admin'));
        $count = $result['bookings']->count();
        $skipped = count($result['skipped']);
        $first = $result['bookings']->first();

        $message = $count === 1 ? 'Belegung angelegt' : "{$count} Termine angelegt";
        $message .= match (true) {
            ! $first->isPending() => '.',
            $first->approvals()->exists() => ' und für deinen Verein freigegeben. Die übrigen Vereine müssen noch zustimmen.',
            default => ' – wartet auf Freigabe durch die zuständigen Vereine.',
        };
        if ($skipped) {
            $message .= " {$skipped} Termin(e) wegen Überschneidung übersprungen.";
        }

        return redirect()->route('calendar', ['date' => $result['bookings']->first()->starts_at->toDateString()])
            ->with('success', $message);
    }

    public function edit(Request $request, Booking $booking): Response
    {
        Gate::authorize('update', $booking);
        $booking->load(['rooms', 'series', 'approvals.club', 'approvals.user:id,name', 'creator:id,name,club_id', 'creator.club']);

        return Inertia::render('bookings/Form', [
            'rooms' => BookingPresenter::rooms(true, $request->user()),
            'booking' => [
                ...BookingPresenter::member($booking, $request->user()),
                'start_date' => $booking->starts_at->toDateString(),
                'start_time' => $booking->starts_at->format('H:i'),
                'end_date' => $booking->ends_at->toDateString(),
                'end_time' => $booking->ends_at->format('H:i'),
            ],
            'prefill' => [],
        ]);
    }

    public function update(BookingFormRequest $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('update', $booking);
        $data = $request->bookingData();
        $data['recurrence'] = null;

        $count = $this->service->update($booking, $data, $request->user(), $request->boolean('apply_to_series'));
        $booking->refresh();

        $message = $count > 1 ? "{$count} Termine aktualisiert." : 'Belegung aktualisiert.';
        if ($booking->isPending() && ! $request->user()->isAdmin()) {
            $message .= ' Die Änderung muss erneut freigegeben werden.';
        }

        return redirect()->route('calendar', ['date' => $booking->starts_at->toDateString()])->with('success', $message);
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('cancel', $booking);
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
            'scope' => ['nullable', Rule::in(['single', 'following'])],
        ]);

        $targets = $this->scopeTargets($booking, $validated['scope'] ?? 'single')
            ->filter(fn (Booking $b) => $request->user()->can('cancel', $b));
        $this->service->cancel($targets, $request->user(), $validated['reason'] ?? null);

        return back()->with('success', $targets->count() > 1 ? "{$targets->count()} Termine storniert." : 'Belegung storniert.');
    }

    /**
     * Konfliktvorschau für das Formular (JSON).
     */
    public function preview(BookingFormRequest $request): JsonResponse
    {
        $data = $request->bookingData();
        $ignore = $request->integer('ignore_id') ? [$request->integer('ignore_id')] : [];

        return response()->json([
            'slots' => $this->service->preview($data['starts_at'], $data['ends_at'], $data['recurrence'], $data['room_ids'], $data['is_whole_house'], $ignore),
        ]);
    }

    /**
     * @return Collection<int, Booking>
     */
    public static function scopeTargets(Booking $booking, string $scope)
    {
        if ($scope === 'following' && $booking->series_id) {
            return Booking::query()
                ->where('series_id', $booking->series_id)
                ->where('starts_at', '>=', $booking->starts_at)
                ->orderBy('starts_at')
                ->get();
        }

        return new EloquentCollection([$booking]);
    }
}
