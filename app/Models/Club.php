<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Club extends Model
{
    protected $fillable = ['name', 'short_name', 'color', 'sort_order'];

    protected $hidden = ['feed_token'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function page(): HasOne
    {
        return $this->hasOne(Page::class);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /** Erzeugt einen neuen geheimen Feed-Link; der alte funktioniert danach nicht mehr. */
    public function regenerateFeedToken(): void
    {
        $this->forceFill(['feed_token' => Str::random(40)])->save();
    }

    public function label(): string
    {
        return $this->short_name ?: $this->name;
    }

    /**
     * IDs aller Vereine (für gemeinsam genutzte Räume), pro Request zwischengespeichert.
     *
     * @return list<int>
     */
    public static function allIds(): array
    {
        return Cache::driver('array')->rememberForever('club-ids', fn () => static::query()->ordered()->pluck('id')->all());
    }

    /**
     * Alle Vereine nach ID, pro Request zwischengespeichert.
     *
     * @return Collection<int, self>
     */
    public static function byId()
    {
        return Cache::driver('array')->rememberForever('clubs-by-id', fn () => static::query()->get()->keyBy('id'));
    }

    protected static function booted(): void
    {
        // Neue Vereine ans Ende der Reihenfolge
        static::creating(function (Club $club) {
            $club->feed_token ??= Str::random(40);
            if (! $club->sort_order) {
                $club->sort_order = (int) static::query()->max('sort_order') + 1;
            }
        });
        // Jeder Verein bekommt automatisch eine eigene öffentliche Seite
        static::created(fn (Club $club) => Page::query()->create([
            'type' => Page::TYPE_CLUB, 'club_id' => $club->id, 'title' => $club->name,
            'slug' => Page::uniqueSlug(Page::TYPE_CLUB, $club->short_name ?: $club->name),
        ]));
        static::updated(function (Club $club) {
            if ($club->wasChanged('name') && $club->page && $club->page->title === $club->getOriginal('name')) {
                $club->page->update(['title' => $club->name]);
            }
        });

        $flush = function () {
            Cache::driver('array')->forget('club-ids');
            Cache::driver('array')->forget('clubs-by-id');
        };
        static::saved($flush);
        static::deleted($flush);
    }
}
