<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingApproval;
use App\Models\BookingRequest;
use App\Models\BookingSeries;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\BookingAwaitingApprovalNotification;
use App\Notifications\BookingStatusNotification;
use App\Notifications\GuestRequestAnsweredNotification;
use App\Notifications\GuestRequestForApproversNotification;
use App\Notifications\GuestRequestReceivedNotification;
use App\Support\Approvals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

class BookingService
{
    public function __construct(
        private RecurrenceService $recurrence,
        private AvailabilityService $availability,
        private PriceCalculator $prices,
    ) {}

    /**
     * Legt eine Einzel- oder Serienbuchung an.
     *
     * @param  array<string, mixed>  $data  normalisierte Daten (siehe BookingFormRequest::bookingData())
     * @return array{bookings: Collection<int, Booking>, skipped: list<array<string, mixed>>}
     */
    public function create(array $data, User $user, bool $asAdmin = true): array
    {
        /** @var CarbonImmutable $start */
        $start = $data['starts_at'];
        /** @var CarbonImmutable $end */
        $end = $data['ends_at'];
        $recurrence = $data['recurrence'] ?? null;

        $slots = $this->slots($start, $end, $recurrence);
        // Admins bestätigen sofort – außer ein Admin mit Verein handelt ausdrücklich nur für seinen Verein.
        $status = Approvals::actsForAllClubs($user, $asAdmin) ? Booking::STATUS_CONFIRMED : Booking::STATUS_PENDING;

        $result = DB::transaction(function () use ($data, $user, $slots, $recurrence, $status, $start, $end) {
            $this->lockRooms($data['room_ids'], $data['is_whole_house']);

            [$free, $skipped] = $this->partitionByConflicts($slots, $data['room_ids'], $data['is_whole_house']);

            if ($skipped && empty($data['skip_conflicts'])) {
                throw ValidationException::withMessages([
                    'conflicts' => $this->conflictMessage($skipped),
                ])->errorBag('default');
            }

            if (! $free) {
                throw ValidationException::withMessages(['conflicts' => 'Alle Termine kollidieren mit bestehenden Belegungen.']);
            }

            $series = null;
            if ($recurrence) {
                $series = BookingSeries::query()->create([
                    'frequency' => $recurrence['frequency'],
                    'interval' => $recurrence['interval'],
                    'weekdays' => $recurrence['frequency'] === 'weekly' ? $recurrence['weekdays'] : null,
                    'monthly_mode' => $recurrence['frequency'] === 'monthly' ? $recurrence['monthly_mode'] : null,
                    'starts_on' => $start->toDateString(),
                    'ends_on' => $recurrence['ends_on'] ?? null,
                    'occurrences' => $recurrence['occurrences'] ?? null,
                    'start_time' => $start->format('H:i'),
                    'end_time' => $end->format('H:i'),
                    'created_by' => $user->id,
                ]);
            }

            $rooms = Room::query()->whereIn('id', $data['room_ids'])->get();
            $bookings = collect();
            foreach ($free as [$s, $e]) {
                $price = array_key_exists('price', $data) && $data['price'] !== null
                    ? $data['price']
                    : (! empty($data['contact_name']) ? $this->prices->estimate($s, $e, $rooms, $data['is_whole_house']) : null);

                $booking = Booking::query()->create([
                    'series_id' => $series?->id,
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'is_title_public' => (bool) ($data['is_title_public'] ?? false),
                    'starts_at' => $s,
                    'ends_at' => $e,
                    'is_whole_house' => $data['is_whole_house'],
                    'status' => $status,
                    'contact_name' => $data['contact_name'] ?? null,
                    'contact_email' => $data['contact_email'] ?? null,
                    'contact_phone' => $data['contact_phone'] ?? null,
                    'attendees' => $data['attendees'] ?? null,
                    'price' => $price,
                    'internal_note' => $data['internal_note'] ?? null,
                    'created_by' => $user->id,
                    'approved_by' => $status === Booking::STATUS_CONFIRMED ? $user->id : null,
                    'approved_at' => $status === Booking::STATUS_CONFIRMED ? now() : null,
                ]);
                $booking->rooms()->sync($data['is_whole_house'] ? [] : $data['room_ids']);
                $bookings->push($booking);
            }

            ActivityLog::record($series ? 'series.created' : 'booking.created', $series ?? $bookings->first(), [
                'title' => $data['title'],
                'count' => $bookings->count(),
                'skipped' => count($skipped),
                'status' => $status,
            ]);

            // Genehmiger (und Admins, die nur für ihren Verein handeln) stimmen für ihren Verein automatisch zu.
            if ($status === Booking::STATUS_PENDING && $user->club_id !== null && ($user->isApprover() || $user->isAdmin())) {
                foreach ($bookings as $booking) {
                    $this->recordApproval($booking, $user);
                }
            }

            return ['bookings' => $bookings, 'skipped' => $skipped];
        });

        $pending = $result['bookings']->filter(fn (Booking $b) => $b->isPending());
        if ($pending->isNotEmpty()) {
            $this->notifyApprovers($pending, $user);
        }

        return $result;
    }

    /**
     * Aktualisiert eine Buchung. Bei $applyToSeries werden alle zukünftigen,
     * aktiven Termine der Serie angepasst (Datum bleibt, Uhrzeit wird übernommen).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Booking $booking, array $data, User $user, bool $applyToSeries = false): int
    {
        return DB::transaction(function () use ($booking, $data, $user, $applyToSeries) {
            $this->lockRooms($data['room_ids'], $data['is_whole_house']);

            /** @var CarbonImmutable $start */
            $start = $data['starts_at'];
            /** @var CarbonImmutable $end */
            $end = $data['ends_at'];

            $targets = $applyToSeries && $booking->series_id
                ? Booking::query()->where('series_id', $booking->series_id)
                    ->where('starts_at', '>=', $booking->starts_at->copy()->startOfDay())
                    ->blocking()->orderBy('starts_at')->get()
                : collect([$booking]);

            $ignore = $targets->pluck('id')->all();
            $plan = [];
            $conflicts = [];
            $duration = $start->diffInMinutes($end);

            foreach ($targets as $target) {
                if ($target->is($booking)) {
                    [$s, $e] = [$start, $end];
                } else {
                    $s = CarbonImmutable::parse($target->starts_at->toDateString().' '.$start->format('H:i'));
                    $e = $s->addMinutes($duration);
                }
                $found = $this->availability->conflicts($s, $e, $data['room_ids'], $data['is_whole_house'], $ignore);
                if ($found->isNotEmpty()) {
                    $conflicts[] = ['starts_at' => $s, 'ends_at' => $e, 'with' => $found];
                }
                $plan[] = [$target, $s, $e];
            }

            if ($conflicts) {
                throw ValidationException::withMessages(['conflicts' => $this->conflictMessage($conflicts)]);
            }

            // Ändern sich Zeit oder Räume, müssen die Vereine erneut zustimmen (außer ein Admin ändert).
            $needsApproval = ! $user->isAdmin();
            $newRooms = $data['is_whole_house'] ? [] : collect($data['room_ids'])->map(fn ($id) => (int) $id)->sort()->values()->all();
            $reapproval = collect();

            foreach ($plan as [$target, $s, $e]) {
                $oldRooms = $target->is_whole_house ? [] : $target->rooms->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                $target->fill([
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'is_title_public' => (bool) ($data['is_title_public'] ?? false),
                    'starts_at' => $s,
                    'ends_at' => $e,
                    'is_whole_house' => $data['is_whole_house'],
                    'contact_name' => $data['contact_name'] ?? null,
                    'contact_email' => $data['contact_email'] ?? null,
                    'contact_phone' => $data['contact_phone'] ?? null,
                    'attendees' => $data['attendees'] ?? null,
                    'internal_note' => $data['internal_note'] ?? $target->internal_note,
                ]);
                if (array_key_exists('price', $data)) {
                    $target->price = $data['price'];
                }
                $relevant = $target->isDirty(['starts_at', 'ends_at', 'is_whole_house']) || $oldRooms !== $newRooms;
                if ($needsApproval && $relevant) {
                    $target->status = Booking::STATUS_PENDING;
                    $target->approved_by = null;
                    $target->approved_at = null;
                    $target->approvals()->delete();
                }
                $target->save();
                $target->rooms()->sync($data['is_whole_house'] ? [] : $data['room_ids']);

                if ($needsApproval && $relevant) {
                    $target->unsetRelation('rooms')->unsetRelation('approvals');
                    if ($user->isApprover()) {
                        $this->recordApproval($target, $user);
                    }
                    if ($target->isPending()) {
                        $reapproval->push($target);
                    }
                }
            }

            ActivityLog::record('booking.updated', $booking, ['count' => count($plan), 'series' => $applyToSeries]);

            if ($reapproval->isNotEmpty()) {
                DB::afterCommit(fn () => $this->notifyApprovers($reapproval, $user));
            }

            return count($plan);
        });
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     */
    /**
     * Genehmiger (und Admins mit Verein im Normalfall) erteilen die Zustimmung ihres Vereins;
     * bestätigt ist die Buchung, sobald alle betroffenen Vereine zugestimmt haben.
     * Mit $asAdmin gibt ein Admin die Buchung sofort für alle Vereine frei.
     * Admins ohne Verein geben immer als Admin frei.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return array{confirmed: int, approved: int}
     */
    public function approve(Collection $bookings, User $user, bool $asAdmin = false, ?string $guestMessage = null, ?float $price = null): array
    {
        $asAdmin = Approvals::actsForAllClubs($user, $asAdmin);

        $bookings = $bookings->filter(fn (Booking $b) => $asAdmin
            ? $user->can('approve', $b)
            : $user->can('approveForClub', $b))->values();
        if ($bookings->isEmpty()) {
            return ['confirmed' => 0, 'approved' => 0];
        }

        // Gast-Anfragen blockieren nicht; kollidieren sie inzwischen mit einer Buchung, können sie nur abgelehnt werden.
        foreach ($bookings->filter(fn (Booking $b) => $b->isExternal()) as $b) {
            $b->loadMissing('rooms');
            $found = $this->availability->conflicts($b->starts_at, $b->ends_at, $b->rooms->pluck('id')->all(), $b->is_whole_house, [$b->id]);
            if ($found->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'approve' => "„{$b->title}“ überschneidet sich inzwischen mit „{$found->pluck('title')->join('“, „')}“ und kann nur noch abgelehnt werden.",
                ]);
            }
        }

        $confirmed = DB::transaction(function () use ($bookings, $user, $asAdmin, $guestMessage, $price) {
            $confirmed = collect();
            foreach ($bookings as $b) {
                if ($b->isExternal()) {
                    if ($price !== null) {
                        $b->update(['price' => $price]);
                    }
                    if (filled($guestMessage)) {
                        BookingRequest::query()->whereKey($b->booking_request_id)->update(['response_message' => $guestMessage]);
                    }
                }
                if ($asAdmin) {
                    $this->confirm($b, $user);
                } else {
                    $this->recordApproval($b, $user);
                }
                if ($b->status === Booking::STATUS_CONFIRMED) {
                    $confirmed->push($b);
                }
            }
            ActivityLog::record('booking.approved', $bookings->first(), array_filter([
                'count' => $bookings->count(),
                'club' => $asAdmin ? null : $user->club?->name,
                'als_admin' => $asAdmin ? 'ja' : null,
                'confirmed' => $confirmed->count(),
            ]));

            return $confirmed;
        });

        if ($confirmed->isNotEmpty()) {
            $this->afterStatusChange($confirmed, $user);
        }

        return ['confirmed' => $confirmed->count(), 'approved' => $bookings->count()];
    }

    /**
     * Speichert die Zustimmung des Vereins von $user und bestätigt die Buchung,
     * wenn damit alle nötigen Zustimmungen vorliegen.
     */
    private function recordApproval(Booking $booking, User $user): void
    {
        $booking->loadMissing(['rooms', 'approvals']);

        if (! $user->club_id || ! in_array($user->club_id, $booking->requiredClubIds(), true)) {
            return;
        }

        BookingApproval::query()->firstOrCreate(
            ['booking_id' => $booking->id, 'club_id' => $user->club_id],
            ['user_id' => $user->id],
        );
        $booking->load('approvals');

        if ($booking->isPending() && $booking->missingClubIds() === []) {
            $this->confirm($booking, $user);
        }
    }

    private function confirm(Booking $booking, User $user): void
    {
        $booking->update([
            'status' => Booking::STATUS_CONFIRMED,
            'approved_by' => $user->id,
            'approved_at' => now(),
            'status_reason' => null,
        ]);
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     */
    public function reject(Collection $bookings, User $user, ?string $reason): void
    {
        $this->changeStatus($bookings->filter(fn (Booking $b) => $user->can('reject', $b)), Booking::STATUS_REJECTED, $user, $reason, 'booking.rejected');
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     */
    public function cancel(Collection $bookings, User $user, ?string $reason): void
    {
        $this->changeStatus($bookings->filter(fn (Booking $b) => $b->isActive()), Booking::STATUS_CANCELLED, $user, $reason, 'booking.cancelled');
    }

    /**
     * Speichert eine externe Anfrage und verschickt Benachrichtigungen.
     *
     * @param  array<string, mixed>  $data
     */
    public function submitRequest(array $data): BookingRequest
    {
        $rooms = Room::query()->active()->guestBookable()->whereIn('id', $data['room_ids'])->get();

        $request = DB::transaction(function () use ($data, $rooms) {
            $req = BookingRequest::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'organization' => $data['organization'] ?? null,
                'purpose' => $data['purpose'],
                'attendees' => $data['attendees'] ?? null,
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'is_whole_house' => $data['is_whole_house'],
                'message' => $data['message'] ?? null,
                'price_estimate' => $this->prices->estimate($data['starts_at'], $data['ends_at'], $rooms, $data['is_whole_house']),
                'privacy_accepted_at' => now(),
            ]);
            $req->rooms()->sync($data['is_whole_house'] ? [] : $rooms->pluck('id'));

            // Direkt als vorgemerkte externe Buchung – landet bei den Genehmigern der betroffenen Vereine.
            $booking = Booking::query()->create([
                'booking_request_id' => $req->id,
                'title' => $data['purpose'].(! empty($data['organization']) ? " ({$data['organization']})" : ''),
                'description' => $data['message'] ?? null,
                'is_title_public' => false,
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'is_whole_house' => $data['is_whole_house'],
                'status' => Booking::STATUS_PENDING,
                'contact_name' => $data['name'].(! empty($data['organization']) ? " ({$data['organization']})" : ''),
                'contact_email' => $data['email'],
                'contact_phone' => $data['phone'] ?? null,
                'attendees' => $data['attendees'] ?? null,
                'price' => $req->price_estimate,
            ]);
            $booking->rooms()->sync($data['is_whole_house'] ? [] : $rooms->pluck('id'));
            ActivityLog::record('request.received', $booking, ['anlass' => $data['purpose']]);

            return $req;
        });

        $request->load('rooms');
        $this->safeNotify(fn () => Notification::route('mail', $request->email)->notify(new GuestRequestReceivedNotification($request)));
        $this->notifyUsers(
            Approvals::recipientsFor(Approvals::clubsForRooms($request->rooms, $request->is_whole_house)),
            new GuestRequestForApproversNotification($request),
        );

        return $request;
    }

    /**
     * Nimmt eine externe Anfrage an und übernimmt sie als Belegung.
     *
     * @param  array<string, mixed>  $data
     */
    /**
     * Prüft Termine auf Konflikte, ohne zu speichern (für die Vorschau im Formular).
     *
     * @param  array<int>  $roomIds
     * @param  array<string, mixed>|null  $recurrence
     * @return list<array{starts_at:string, ends_at:string, conflicts:list<array<string,mixed>>}>
     */
    public function preview(CarbonImmutable $start, CarbonImmutable $end, ?array $recurrence, array $roomIds, bool $wholeHouse, array $ignoreIds = []): array
    {
        return collect($this->slots($start, $end, $recurrence))->map(function ($slot) use ($roomIds, $wholeHouse, $ignoreIds) {
            [$s, $e] = $slot;
            $found = $this->availability->conflicts($s, $e, $roomIds, $wholeHouse, $ignoreIds);

            return [
                'starts_at' => $s->toIso8601String(),
                'ends_at' => $e->toIso8601String(),
                'conflicts' => $found->map(fn (Booking $b) => [
                    'id' => $b->id,
                    'title' => $b->title,
                    'starts_at' => $b->starts_at->toIso8601String(),
                    'ends_at' => $b->ends_at->toIso8601String(),
                ])->values()->all(),
            ];
        })->all();
    }

    /**
     * @param  array<string, mixed>|null  $recurrence
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public function slots(CarbonImmutable $start, CarbonImmutable $end, ?array $recurrence): array
    {
        if (! $recurrence) {
            return [[$start, $end]];
        }

        $duration = $start->diffInMinutes($end);
        $limit = $start->addDays((int) Setting::get('max_booking_days_ahead', '730'));
        $dates = $this->recurrence->dates([...$recurrence, 'starts_on' => $start->toDateString()], $limit);

        return array_map(function (CarbonImmutable $date) use ($start, $duration) {
            $s = $date->setTime($start->hour, $start->minute);

            return [$s, $s->addMinutes($duration)];
        }, $dates);
    }

    /**
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $slots
     * @param  array<int>  $roomIds
     * @return array{0: list<array{0: CarbonImmutable, 1: CarbonImmutable}>, 1: list<array<string, mixed>>}
     */
    private function partitionByConflicts(array $slots, array $roomIds, bool $wholeHouse): array
    {
        $free = [];
        $skipped = [];
        foreach ($slots as [$s, $e]) {
            $found = $this->availability->conflicts($s, $e, $roomIds, $wholeHouse);
            if ($found->isEmpty()) {
                $free[] = [$s, $e];
            } else {
                $skipped[] = ['starts_at' => $s, 'ends_at' => $e, 'with' => $found];
            }
        }

        return [$free, $skipped];
    }

    /**
     * @param  list<array<string, mixed>>  $conflicts
     */
    private function conflictMessage(array $conflicts): string
    {
        $lines = collect($conflicts)->take(5)->map(function ($c) {
            $with = $c['with']->map(fn (Booking $b) => $b->title)->join(', ');

            return $c['starts_at']->format('d.m.Y H:i').' (belegt durch: '.$with.')';
        });
        $more = count($conflicts) > 5 ? ' … und '.(count($conflicts) - 5).' weitere' : '';

        return 'Zeitraum bereits belegt: '.$lines->join('; ').$more;
    }

    /**
     * Sperrt die betroffenen Räume für die Dauer der Transaktion (MySQL/MariaDB),
     * damit parallele Buchungen nicht gleichzeitig durchrutschen.
     *
     * @param  array<int>  $roomIds
     */
    private function lockRooms(array $roomIds, bool $wholeHouse): void
    {
        Room::query()
            ->when(! $wholeHouse, fn ($q) => $q->whereIn('id', $roomIds))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     */
    private function changeStatus(Collection $bookings, string $status, User $user, ?string $reason, string $action): void
    {
        if ($bookings->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($bookings, $status, $reason, $action) {
            foreach ($bookings as $b) {
                $b->update(['status' => $status, 'status_reason' => $reason]);
            }
            ActivityLog::record($action, $bookings->first(), ['count' => $bookings->count(), 'reason' => $reason]);
        });

        $this->afterStatusChange($bookings, $user);
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     */
    private function afterStatusChange(Collection $bookings, User $actor): void
    {
        $first = $bookings->sortBy('starts_at')->first()->fresh(['rooms', 'creator', 'request.rooms']);

        if ($first->creator && $first->creator->id !== $actor->id && $first->creator->is_active) {
            $this->safeNotify(fn () => $first->creator->notify(new BookingStatusNotification($first, $bookings->count() - 1)));
        }

        // Gäste werden informiert, sobald ihre Buchung bestätigt, abgelehnt oder storniert ist.
        if ($first->request && in_array($first->status, [Booking::STATUS_CONFIRMED, Booking::STATUS_REJECTED, Booking::STATUS_CANCELLED], true)) {
            $this->notifyRequester($first->request->load('booking'), $first->status === Booking::STATUS_CONFIRMED,
                $first->status === Booking::STATUS_CONFIRMED ? $first->request->response_message : $first->status_reason);
        }
    }

    private function notifyRequester(BookingRequest $request, bool $accepted, ?string $message): void
    {
        if ($request->anonymized_at) {
            return;
        }
        $this->safeNotify(fn () => Notification::route('mail', $request->email)
            ->notify(new GuestRequestAnsweredNotification($request, $accepted, $message)));
    }

    /**
     * Informiert die Genehmiger der Vereine, deren Zustimmung noch fehlt.
     *
     * @param  Collection<int, Booking>  $pending
     */
    private function notifyApprovers(Collection $pending, User $actor): void
    {
        $first = $pending->sortBy('starts_at')->first()->fresh(['rooms', 'approvals', 'creator']);
        $missing = $pending->flatMap(fn (Booking $b) => $b->fresh(['rooms', 'approvals'])->missingClubIds())->unique()->values()->all();

        $this->notifyUsers(
            Approvals::recipientsFor($missing),
            new BookingAwaitingApprovalNotification($first, $pending->count() - 1),
            $actor,
        );
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function notifyUsers(Collection $users, object $notification, ?User $except = null): void
    {
        $users = $users->reject(fn (User $u) => $except && $u->is($except));
        $this->safeNotify(function () use ($users, $notification) {
            Notification::send($users, $notification);
            if ($extra = Setting::get('notification_email')) {
                if (! $users->contains('email', $extra)) {
                    Notification::route('mail', $extra)->notify($notification);
                }
            }
        });
    }

    /**
     * Mailfehler (z. B. SMTP nicht erreichbar) dürfen die Buchung nicht verhindern.
     */
    private function safeNotify(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            Log::warning('Benachrichtigung fehlgeschlagen: '.$e->getMessage());
        }
    }
}
