<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Room extends Model
{
    protected $fillable = ['club_id', 'name', 'description', 'capacity', 'color', 'price_per_hour', 'price_per_day', 'is_active', 'bookable_by_guests', 'bookable_by_other_clubs', 'sort_order'];

    protected $attributes = ['bookable_by_guests' => true, 'bookable_by_other_clubs' => true];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'bookable_by_guests' => 'boolean',
            'bookable_by_other_clubs' => 'boolean',
            'capacity' => 'integer',
            'price_per_hour' => 'decimal:2',
            'price_per_day' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    /** Leer = gemeinsam genutzt. */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function isShared(): bool
    {
        return $this->club_id === null;
    }

    /**
     * Darf dieses Mitglied den Raum einzeln buchen? Admins immer; gemeinsam genutzte Räume alle;
     * Vereinsräume andere Vereine nur, wenn „Für andere Vereine buchbar“ gesetzt ist.
     * („Ganzes Vereinsheim“ bleibt für alle buchbar – dort stimmen ohnehin alle Vereine zu.)
     */
    public function isBookableBy(User $user): bool
    {
        return $user->isAdmin()
            || $this->isShared()
            || $this->bookable_by_other_clubs
            || $user->club_id === $this->club_id;
    }

    public function page(): HasOne
    {
        return $this->hasOne(Page::class);
    }

    protected static function booted(): void
    {
        // Neue Räume ans Ende der Reihenfolge
        static::creating(function (Room $room) {
            if (! $room->sort_order) {
                $room->sort_order = (int) static::query()->max('sort_order') + 1;
            }
        });
        // Jeder Raum bekommt automatisch eine eigene öffentliche Seite
        static::created(fn (Room $room) => Page::query()->create([
            'type' => Page::TYPE_ROOM, 'room_id' => $room->id, 'title' => $room->name, 'intro' => $room->description,
            'slug' => Page::uniqueSlug(Page::TYPE_ROOM, $room->name),
        ]));
        static::updated(function (Room $room) {
            if ($room->wasChanged('name') && $room->page && $room->page->title === $room->getOriginal('name')) {
                $room->page->update(['title' => $room->name]);
            }
        });
    }

    public function bookings(): BelongsToMany
    {
        return $this->belongsToMany(Booking::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Räume, die Gäste anfragen dürfen – nur diese erscheinen öffentlich. */
    public function scopeGuestBookable(Builder $query): Builder
    {
        return $query->where('bookable_by_guests', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }
}
