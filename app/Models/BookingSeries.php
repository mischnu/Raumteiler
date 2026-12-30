<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookingSeries extends Model
{
    protected $table = 'booking_series';

    protected $fillable = ['frequency', 'interval', 'weekdays', 'monthly_mode', 'starts_on', 'ends_on', 'occurrences', 'start_time', 'end_time', 'created_by'];

    protected function casts(): array
    {
        return [
            'weekdays' => 'array',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'interval' => 'integer',
            'occurrences' => 'integer',
        ];
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'series_id')->orderBy('starts_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Menschenlesbare Beschreibung der Wiederholung.
     */
    public function describe(): string
    {
        $days = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];
        $text = match ($this->frequency) {
            'daily' => $this->interval === 1 ? 'Täglich' : "Alle {$this->interval} Tage",
            'weekly' => ($this->interval === 1 ? 'Wöchentlich' : "Alle {$this->interval} Wochen")
                .($this->weekdays ? ' am '.collect($this->weekdays)->map(fn ($d) => $days[$d] ?? $d)->join(', ') : ''),
            'monthly' => ($this->interval === 1 ? 'Monatlich' : "Alle {$this->interval} Monate")
                .($this->monthly_mode === 'nth_weekday' ? ' (gleicher Wochentag)' : ' (gleicher Tag im Monat)'),
            default => 'Wiederkehrend',
        };

        if ($this->ends_on) {
            $text .= ' bis '.$this->ends_on->format('d.m.Y');
        } elseif ($this->occurrences) {
            $text .= ", {$this->occurrences} Termine";
        }

        return $text;
    }
}
