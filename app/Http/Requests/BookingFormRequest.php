<?php

namespace App\Http\Requests;

use App\Models\Room;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Gemeinsame Validierung für das Anlegen/Bearbeiten von Belegungen.
 */
class BookingFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $isAdmin = $this->user()->isAdmin();

        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_title_public' => ['boolean'],
            'is_whole_house' => ['boolean'],
            'room_ids' => ['array', Rule::requiredIf(! $this->boolean('is_whole_house'))],
            'room_ids.*' => ['integer', Rule::exists('rooms', 'id')->where('is_active', true)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_date' => ['required', 'date_format:Y-m-d'],
            'end_time' => ['required', 'date_format:H:i'],
            'recurrence' => ['nullable', 'array'],
            'recurrence.frequency' => ['nullable', Rule::in(['none', 'daily', 'weekly', 'monthly'])],
            'recurrence.interval' => ['nullable', 'integer', 'min:1', 'max:52'],
            'recurrence.weekdays' => ['nullable', 'array'],
            'recurrence.weekdays.*' => ['integer', 'between:1,7'],
            'recurrence.monthly_mode' => ['nullable', Rule::in(['day_of_month', 'nth_weekday'])],
            'recurrence.end_mode' => ['nullable', Rule::in(['until', 'count'])],
            'recurrence.ends_on' => ['nullable', 'date_format:Y-m-d'],
            'recurrence.occurrences' => ['nullable', 'integer', 'min:2', 'max:400'],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'contact_email' => ['nullable', 'email', 'max:150'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'attendees' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'price' => $isAdmin ? ['nullable', 'numeric', 'min:0', 'max:100000'] : ['prohibited'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            'skip_conflicts' => ['boolean'],
            'apply_to_series' => ['boolean'],
            'as_admin' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'Titel',
            'room_ids' => 'Räume',
            'start_date' => 'Startdatum',
            'start_time' => 'Startzeit',
            'end_date' => 'Enddatum',
            'end_time' => 'Endzeit',
            'recurrence.ends_on' => 'Enddatum der Serie',
            'recurrence.occurrences' => 'Anzahl Termine',
            'contact_email' => 'E-Mail',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            [$start, $end] = $this->period();

            if ($end->lessThanOrEqualTo($start)) {
                $validator->errors()->add('end_time', 'Das Ende muss nach dem Beginn liegen.');
            }

            $max = (int) Setting::get('max_booking_days_ahead', '730');
            if ($start->greaterThan(now()->addDays($max))) {
                $validator->errors()->add('start_date', "Buchungen sind höchstens {$max} Tage im Voraus möglich.");
            }

            if (! $this->user()->isAdmin() && $this->isMethod('post') && $start->lessThan(now()->subMinutes(15))) {
                $validator->errors()->add('start_date', 'Der Beginn liegt in der Vergangenheit.');
            }

            // „Für andere Vereine buchbar“: Vereinsräume ohne diese Freigabe darf nur der eigene Verein
            // buchen. Räume, die schon zur bearbeiteten Buchung gehören, bleiben erlaubt.
            if (! $this->boolean('is_whole_house')) {
                $existing = $this->route('booking')?->rooms()->pluck('rooms.id')->all() ?? [];
                $blocked = Room::query()->with('club')
                    ->whereIn('id', $this->input('room_ids', []))
                    ->whereNotIn('id', $existing)
                    ->get()
                    ->reject(fn (Room $room) => $room->isBookableBy($this->user()));
                foreach ($blocked as $room) {
                    $validator->errors()->add('room_ids', "„{$room->name}“ ist nur für Mitglieder des Vereins „{$room->club?->label()}“ buchbar.");
                }
            }

            if ($rec = $this->recurrenceRule()) {
                if ($start->diffInMinutes($end) > 24 * 60) {
                    $validator->errors()->add('end_time', 'Wiederkehrende Termine dürfen höchstens 24 Stunden dauern.');
                }
                if (empty($rec['ends_on']) && empty($rec['occurrences'])) {
                    $validator->errors()->add('recurrence.ends_on', 'Bitte ein Enddatum oder eine Anzahl Termine angeben.');
                }
                if (! empty($rec['ends_on']) && $rec['ends_on'] < $start->toDateString()) {
                    $validator->errors()->add('recurrence.ends_on', 'Das Serienende muss nach dem ersten Termin liegen.');
                }
            }
        }];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function period(): array
    {
        return [
            CarbonImmutable::createFromFormat('Y-m-d H:i', $this->input('start_date').' '.$this->input('start_time'))->startOfMinute(),
            CarbonImmutable::createFromFormat('Y-m-d H:i', $this->input('end_date').' '.$this->input('end_time'))->startOfMinute(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function recurrenceRule(): ?array
    {
        $r = $this->input('recurrence');
        if (! is_array($r) || empty($r['frequency']) || $r['frequency'] === 'none') {
            return null;
        }
        $endMode = $r['end_mode'] ?? (! empty($r['occurrences']) ? 'count' : 'until');

        return [
            'frequency' => $r['frequency'],
            'interval' => (int) ($r['interval'] ?? 1),
            'weekdays' => array_values(array_map('intval', $r['weekdays'] ?? [])),
            'monthly_mode' => $r['monthly_mode'] ?? 'day_of_month',
            'ends_on' => $endMode === 'until' ? ($r['ends_on'] ?? null) : null,
            'occurrences' => $endMode === 'count' ? (int) ($r['occurrences'] ?? 0) ?: null : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function bookingData(): array
    {
        [$start, $end] = $this->period();
        $wholeHouse = $this->boolean('is_whole_house');

        $data = [
            ...$this->safe()->only(['title', 'description', 'contact_name', 'contact_email', 'contact_phone', 'attendees', 'internal_note']),
            'is_title_public' => $this->boolean('is_title_public'),
            'is_whole_house' => $wholeHouse,
            'room_ids' => $wholeHouse ? [] : array_values(array_unique(array_map('intval', $this->input('room_ids', [])))),
            'starts_at' => $start,
            'ends_at' => $end,
            'recurrence' => $this->recurrenceRule(),
            'skip_conflicts' => $this->boolean('skip_conflicts'),
        ];

        if ($this->user()->isAdmin() && $this->has('price')) {
            $data['price'] = $this->filled('price') ? (float) $this->input('price') : null;
        }

        return $data;
    }
}
