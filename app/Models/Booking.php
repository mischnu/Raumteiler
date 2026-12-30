<?php

namespace App\Models;

use App\Support\Approvals;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    /** Status, die einen Zeitraum blockieren. */
    public const BLOCKING = [self::STATUS_PENDING, self::STATUS_CONFIRMED];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'is_whole_house' => false,
        'is_title_public' => false,
    ];

    protected $fillable = [
        'series_id', 'booking_request_id', 'title', 'description', 'is_title_public', 'starts_at', 'ends_at',
        'is_whole_house', 'status', 'contact_name', 'contact_email', 'contact_phone', 'attendees', 'price',
        'internal_note', 'status_reason', 'created_by', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'approved_at' => 'datetime',
            'is_title_public' => 'boolean',
            'is_whole_house' => 'boolean',
            'attendees' => 'integer',
            'price' => 'decimal:2',
        ];
    }

    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(BookingApproval::class);
    }

    /**
     * Vereine, die dieser Buchung zustimmen müssen:
     * Vereinsraum → dieser Verein; gemeinsam genutzter Raum / Ganzes Haus → alle Vereine.
     *
     * @return list<int>
     */
    public function requiredClubIds(): array
    {
        return Approvals::clubsForRooms($this->rooms, $this->is_whole_house);
    }

    /** @return list<int> */
    public function approvedClubIds(): array
    {
        return $this->approvals->pluck('club_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> */
    public function missingClubIds(): array
    {
        return array_values(array_diff($this->requiredClubIds(), $this->approvedClubIds()));
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(BookingSeries::class, 'series_id');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(BookingRequest::class, 'booking_request_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Buchungen, die einen Zeitraum belegen: bestätigte und vorgemerkte Buchungen von Mitgliedern.
     * Vorgemerkte Gast-Anfragen (extern) blockieren nicht – Mitglieder haben Vorrang.
     */
    public function scopeBlocking(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where('status', self::STATUS_CONFIRMED)
            ->orWhere(fn (Builder $p) => $p->where('status', self::STATUS_PENDING)->whereNull('booking_request_id')));
    }

    /** Vorgemerkte Gast-Anfragen (noch nicht freigegeben). */
    public function scopeExternalPending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING)->whereNotNull('booking_request_id');
    }

    /** Buchung stammt aus einer Gast-Anfrage. */
    public function isExternal(): bool
    {
        return $this->booking_request_id !== null;
    }

    public function scopeOverlapping(Builder $query, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
    }

    /**
     * Buchungen, die mindestens einen der Räume belegen (Ganzes Haus belegt alle).
     *
     * @param  array<int>  $roomIds
     */
    public function scopeAffectingRooms(Builder $query, array $roomIds, bool $wholeHouse): Builder
    {
        if ($wholeHouse) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($roomIds) {
            $q->where('is_whole_house', true)
                ->orWhereHas('rooms', fn (Builder $r) => $r->whereIn('rooms.id', $roomIds));
        });
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::BLOCKING, true);
    }
}
