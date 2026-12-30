<?php

namespace App\Http\Controllers;

use App\Http\Requests\PublicBookingRequest;
use App\Models\Booking;
use App\Models\Club;
use App\Models\Page;
use App\Models\Room;
use App\Models\Setting;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\HolidayService;
use App\Services\PriceCalculator;
use App\Support\BookingPresenter;
use App\Support\PageRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PublicController extends Controller
{
    public function home(): Response
    {
        return Inertia::render('Welcome', [
            'page' => PageRenderer::render(Page::home()),
            'rooms' => BookingPresenter::publicRooms(),
            'clubs' => Club::query()->with('page')->ordered()->get()
                ->filter(fn (Club $c) => $c->page?->is_published)
                ->map(fn (Club $c) => ['name' => $c->name, 'color' => $c->color, 'url' => $c->page->url()])->values(),
            'address' => Setting::get('address'),
            'wholeHousePrice' => [
                'hour' => Setting::get('whole_house_price_per_hour') ?: null,
                'day' => Setting::get('whole_house_price_per_day') ?: null,
            ],
        ]);
    }

    /**
     * Öffentliche Belegung als „frei/belegt“ (ohne personenbezogene Daten).
     */
    public function events(Request $request): JsonResponse
    {
        [$start, $end] = $this->range($request);

        $events = Booking::query()
            ->blocking()
            ->overlapping($start, $end)
            ->with('rooms:id,club_id,name,color')
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Booking $b) => BookingPresenter::public($b));

        return response()->json($events);
    }

    /**
     * Feiertage und Schulferien für den sichtbaren Kalenderzeitraum.
     */
    public function holidays(Request $request, HolidayService $holidays): JsonResponse
    {
        [$start, $end] = $this->range($request, 400);

        return response()->json($holidays->between($start, $end));
    }

    public function requestForm(Request $request): Response
    {
        return Inertia::render('public/RequestForm', [
            'rooms' => $rooms = BookingPresenter::publicRooms(),
            'formToken' => Crypt::encryptString((string) time()),
            // Vorauswahl nur für Räume, die Gäste auch anfragen dürfen
            'prefill' => $request->only(['start_date', 'start_time', 'end_date', 'end_time'])
                + ($rooms->contains('id', (int) $request->query('room')) ? ['room' => $request->query('room')] : []),
            'privacyUrl' => route('privacy'),
        ]);
    }

    public function storeRequest(PublicBookingRequest $request, BookingService $service, AvailabilityService $availability): RedirectResponse
    {
        $data = $request->requestData();

        if ($availability->conflicts($data['starts_at'], $data['ends_at'], $data['room_ids'], $data['is_whole_house'])->isNotEmpty()) {
            throw ValidationException::withMessages([
                'start_date' => 'Der gewünschte Zeitraum ist leider schon belegt. Bitte wähle einen freien Zeitraum.',
            ]);
        }

        $service->submitRequest($data);

        return redirect()->route('public.request.thanks');
    }

    public function thanks(): Response
    {
        return Inertia::render('public/RequestThanks', [
            'contactEmail' => Setting::get('contact_email'),
        ]);
    }

    public function estimate(Request $request, PriceCalculator $prices): JsonResponse
    {
        $validated = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after:start'],
            'room_ids' => ['array'],
            'room_ids.*' => ['integer'],
            'whole_house' => ['boolean'],
        ]);

        $rooms = Room::query()->active()->guestBookable()->whereIn('id', $validated['room_ids'] ?? [])->get();
        $start = CarbonImmutable::parse($validated['start']);
        $end = CarbonImmutable::parse($validated['end']);

        return response()->json([
            'price' => $prices->estimate($start, $end, $rooms, $request->boolean('whole_house')),
        ]);
    }

    public function imprint(): Response
    {
        return Inertia::render('public/LegalPage', ['title' => 'Impressum', 'content' => Setting::get('imprint')]);
    }

    public function privacy(): Response
    {
        return Inertia::render('public/LegalPage', ['title' => 'Datenschutzerklärung', 'content' => Setting::get('privacy')]);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(Request $request, int $maxDays = 100): array
    {
        $request->validate(['start' => ['required', 'date'], 'end' => ['required', 'date']]);
        $start = CarbonImmutable::parse($request->query('start'))->setTimezone(config('app.timezone'));
        $end = CarbonImmutable::parse($request->query('end'))->setTimezone(config('app.timezone'));

        if ($end->lessThanOrEqualTo($start) || $start->diffInDays($end) > $maxDays) {
            abort(422, 'Ungültiger Zeitraum.');
        }

        return [$start, $end];
    }
}
