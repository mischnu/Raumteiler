<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BookingRequest extends Model
{
    protected $fillable = [
        'name', 'email', 'phone', 'organization', 'purpose', 'attendees', 'starts_at', 'ends_at', 'is_whole_house',
        'message', 'price_estimate', 'response_message', 'privacy_accepted_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'privacy_accepted_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'is_whole_house' => 'boolean',
            'attendees' => 'integer',
            'price_estimate' => 'decimal:2',
        ];
    }

    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class);
    }

    public function booking(): HasOne
    {
        return $this->hasOne(Booking::class);
    }

    /**
     * Entfernt personenbezogene Daten (DSGVO-Löschfrist).
     */
    public function anonymize(): void
    {
        $this->forceFill([
            'name' => 'gelöscht',
            'email' => 'geloescht@invalid',
            'phone' => null,
            'organization' => null,
            'message' => null,
            'response_message' => null,
            'anonymized_at' => now(),
        ])->save();
    }
}
