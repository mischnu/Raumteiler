<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Öffentliche Seite aus Bausteinen.
 *
 * Bausteine (blocks):
 *   {"type":"text","text":"Markdown"}
 *   {"type":"image","media_id":1,"caption":"…"}
 *   {"type":"gallery","media_ids":[1,2,3],"caption":"…"}
 */
class Page extends Model
{
    public const TYPE_HOME = 'home';

    public const TYPE_ROOM = 'room';

    public const TYPE_CLUB = 'club';

    public const TYPE_CUSTOM = 'custom';

    protected $fillable = ['type', 'room_id', 'club_id', 'slug', 'title', 'intro', 'blocks', 'cover_media_id', 'is_published', 'show_in_menu', 'sort_order', 'updated_by'];

    protected $attributes = [
        'blocks' => '[]',
        'is_published' => true,
        'show_in_menu' => false,
    ];

    protected function casts(): array
    {
        return [
            'blocks' => 'array',
            'is_published' => 'boolean',
            'show_in_menu' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'cover_media_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /** Öffentliche Adresse der Seite. */
    public function url(): string
    {
        return match ($this->type) {
            self::TYPE_HOME => route('home'),
            self::TYPE_ROOM => route('pages.room', $this->slug),
            self::TYPE_CLUB => route('pages.club', $this->slug),
            default => route('pages.show', $this->slug),
        };
    }

    public static function home(): self
    {
        return static::query()->firstOrCreate(['type' => self::TYPE_HOME], ['slug' => 'start', 'title' => 'Willkommen']);
    }

    /** Eindeutiger Slug je Seitentyp, z. B. „Küche“ → „kueche“. */
    public static function uniqueSlug(string $type, string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name, '-', 'de') ?: $type;
        $slug = $base;
        for ($i = 2; static::query()->where('type', $type)->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** IDs aller in Bausteinen und als Titelbild verwendeten Bilder. */
    public function mediaIds(): array
    {
        $ids = collect($this->blocks ?? [])->flatMap(fn ($b) => match ($b['type'] ?? null) {
            'image' => [$b['media_id'] ?? null],
            'gallery' => $b['media_ids'] ?? [],
            default => [],
        });

        return $ids->push($this->cover_media_id)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
