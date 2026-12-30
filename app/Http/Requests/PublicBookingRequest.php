<?php

namespace App\Http\Requests;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Anfrageformular für nicht angemeldete Besucher.
 * Spam-Schutz ohne Drittanbieter: Honeypot-Feld + Mindestausfüllzeit + Rate-Limit.
 */
class PublicBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'organization' => ['nullable', 'string', 'max:150'],
            'purpose' => ['required', 'string', 'max:150'],
            'attendees' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'is_whole_house' => ['boolean'],
            'room_ids' => ['array', Rule::requiredIf(! $this->boolean('is_whole_house'))],
            'room_ids.*' => ['integer', Rule::exists('rooms', 'id')->where('is_active', true)->where('bookable_by_guests', true)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_date' => ['required', 'date_format:Y-m-d'],
            'end_time' => ['required', 'date_format:H:i'],
            'message' => ['nullable', 'string', 'max:3000'],
            'privacy' => ['accepted'],
            'website' => ['present', 'max:0'], // Honeypot
            'form_token' => ['required', 'string'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Name',
            'purpose' => 'Anlass',
            'room_ids' => 'Räume',
            'start_date' => 'Datum',
            'privacy' => 'Datenschutzhinweis',
        ];
    }

    public function messages(): array
    {
        return [
            'privacy.accepted' => 'Bitte bestätige den Datenschutzhinweis.',
            'website.max' => 'Die Anfrage konnte nicht verarbeitet werden.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            try {
                $issued = (int) Crypt::decryptString($this->input('form_token'));
            } catch (DecryptException) {
                $issued = 0;
            }
            if ($issued === 0 || time() - $issued < 3 || time() - $issued > 86400) {
                $validator->errors()->add('form_token', 'Das Formular ist abgelaufen. Bitte lade die Seite neu.');

                return;
            }

            [$start, $end] = $this->period();
            if ($end->lessThanOrEqualTo($start)) {
                $validator->errors()->add('end_time', 'Das Ende muss nach dem Beginn liegen.');
            }
            if ($start->lessThan(now())) {
                $validator->errors()->add('start_date', 'Der gewünschte Termin liegt in der Vergangenheit.');
            }
            $max = (int) Setting::get('max_booking_days_ahead', '730');
            if ($start->greaterThan(now()->addDays($max))) {
                $validator->errors()->add('start_date', "Anfragen sind höchstens {$max} Tage im Voraus möglich.");
            }
            if ($start->diffInDays($end) > 14) {
                $validator->errors()->add('end_date', 'Anfragen sind für maximal 14 Tage möglich.');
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
     * @return array<string, mixed>
     */
    public function requestData(): array
    {
        [$start, $end] = $this->period();
        $wholeHouse = $this->boolean('is_whole_house');

        return [
            ...$this->safe()->only(['name', 'email', 'phone', 'organization', 'purpose', 'attendees', 'message']),
            'is_whole_house' => $wholeHouse,
            'room_ids' => $wholeHouse ? [] : array_map('intval', $this->input('room_ids', [])),
            'starts_at' => $start,
            'ends_at' => $end,
        ];
    }
}
