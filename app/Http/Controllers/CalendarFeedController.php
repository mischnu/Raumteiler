<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Club;
use App\Models\Setting;
use App\Support\BookingPresenter;
use App\Support\IcsCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;

/**
 * Kalender-Abos (iCal):
 *  - öffentlicher Gesamtfeed: wie die öffentliche Belegung („Belegt“ bzw. freigegebene Titel),
 *  - Vereinsfeed (geheimer Link): alle Termine in Räumen des Vereins, gemeinsam genutzten Räumen
 *    und im ganzen Haus – mit allen Infos; von Gästen nur der Name, keine Kontaktdaten.
 */
class CalendarFeedController extends Controller
{
    /** Zeitraum des Feeds: etwas Vergangenheit, ausreichend Zukunft. */
    private const PAST_MONTHS = 3;

    private const FUTURE_MONTHS = 18;

    public function public(): Response
    {
        $house = (string) Setting::get('house_name');
        $calendar = new IcsCalendar($house, "Belegung {$house}");

        $this->bookings()->blocking()->get()->each(function (Booking $b) use ($calendar) {
            $public = BookingPresenter::public($b);
            $rooms = implode(', ', $public['rooms']);
            $calendar->add([
                'uid' => $this->uid('public', $b),
                'start' => $b->starts_at,
                'end' => $b->ends_at,
                'summary' => "{$public['title']} – {$rooms}",
                'location' => $rooms,
                'categories' => $public['rooms'],
            ]);
        });

        return $this->respond($calendar, 'Raumteiler.ics', public: true);
    }

    public function club(string $token): Response
    {
        $club = Club::query()->where('feed_token', $token)->firstOrFail();
        $house = (string) Setting::get('house_name');
        $calendar = new IcsCalendar("{$house} – {$club->label()}", "Alle Termine, die den {$club->name} betreffen");

        $this->bookings()
            ->whereIn('status', [Booking::STATUS_CONFIRMED, Booking::STATUS_PENDING])
            ->where(fn (Builder $q) => $q
                ->where('is_whole_house', true)
                ->orWhereHas('rooms', fn (Builder $r) => $r->where('club_id', $club->id)->orWhereNull('club_id')))
            ->with(['creator.club', 'approvals', 'request:id,name,anonymized_at'])
            ->get()
            ->each(function (Booking $b) use ($calendar, $club) {
                $rooms = BookingPresenter::roomNames($b);
                $pending = $b->status === Booking::STATUS_PENDING;
                $title = $b->title.($b->isExternal() ? ' (extern)' : '');

                $calendar->add([
                    'uid' => $this->uid("club{$club->id}", $b),
                    'start' => $b->starts_at,
                    'end' => $b->ends_at,
                    'summary' => ($pending ? '[Vorgemerkt] ' : '').$title.' – '.implode(', ', $rooms),
                    'location' => implode(', ', $rooms),
                    'description' => $this->details($b, $rooms),
                    'categories' => $rooms,
                    'tentative' => $pending,
                    'url' => $pending ? route('approvals.index') : route('calendar'),
                    'updated' => $b->updated_at,
                ]);
            });

        return $this->respond($calendar, 'Raumteiler-'.str($club->label())->slug().'.ics', public: false);
    }

    /**
     * @param  list<string>  $rooms
     */
    private function details(Booking $b, array $rooms): string
    {
        $clubs = Club::byId();
        $lines = ['Räume: '.implode(', ', $rooms)];

        if ($b->status === Booking::STATUS_PENDING) {
            $missing = collect($b->missingClubIds())->map(fn ($id) => $clubs->get($id)?->label())->filter()->join(', ');
            $lines[] = 'Status: Vorgemerkt'.($missing !== '' ? " – Zustimmung fehlt noch von: {$missing}" : '');
        } else {
            $lines[] = 'Status: Bestätigt';
        }

        $lines[] = $b->isExternal()
            ? 'Gebucht von: '.$this->guestName($b).' (extern)'
            : 'Gebucht von: '.($b->creator ? $b->creator->name.($b->creator->club ? " ({$b->creator->club->label()})" : '') : 'unbekannt');

        if ($b->attendees) {
            $lines[] = "Personen: {$b->attendees}";
        }
        if ($b->price !== null) {
            $lines[] = 'Preis: '.number_format((float) $b->price, 2, ',', '.').' €';
        }
        $lines[] = 'Öffentlich sichtbar als: '.($b->is_title_public ? $b->title : '„Belegt“');

        if (filled($b->description)) {
            $lines[] = '';
            $lines[] = $b->description;
        }
        if (filled($b->internal_note)) {
            $lines[] = '';
            $lines[] = 'Interne Notiz: '.$b->internal_note;
        }

        return implode("\n", $lines);
    }

    /** Nur der Name des Gastes – keine Kontaktdaten; nach der DSGVO-Bereinigung „Gast“. */
    private function guestName(Booking $b): string
    {
        $request = $b->request;

        return $request && ! $request->anonymized_at && filled($request->name) ? $request->name : 'Gast';
    }

    /** @return Builder<Booking> */
    private function bookings(): Builder
    {
        return Booking::query()
            ->overlapping(now()->subMonths(self::PAST_MONTHS)->startOfDay(), now()->addMonths(self::FUTURE_MONTHS))
            ->with('rooms:id,club_id,name')
            ->orderBy('starts_at');
    }

    /** Stabile, nicht erratbare Termin-ID (keine Datenbank-IDs nach außen). */
    private function uid(string $feed, Booking $b): string
    {
        $hash = substr(hash_hmac('sha256', "{$feed}:{$b->id}", (string) config('app.key')), 0, 32);

        return $hash.'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'raumteiler');
    }

    private function respond(IcsCalendar $calendar, string $filename, bool $public): Response
    {
        return response($calendar->render(), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => $public ? 'public, max-age=900' : 'private, no-store',
        ]);
    }
}
