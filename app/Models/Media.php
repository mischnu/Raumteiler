<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Hochgeladenes Bild (verkleinert, ohne Metadaten) mit Vorschaubild.
 */
class Media extends Model
{
    protected $table = 'media';

    protected $fillable = ['path', 'thumb_path', 'original_name', 'width', 'height', 'size', 'uploaded_by'];

    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer', 'size' => 'integer'];
    }

    /** Relative URL, unabhängig vom konfigurierten Host. */
    public function url(): string
    {
        return '/storage/'.$this->path;
    }

    public function thumbUrl(): string
    {
        return '/storage/'.$this->thumb_path;
    }

    /**
     * @return array{id: int, url: string, thumb: string, width: int, height: int, name: string}
     */
    public function toPublic(): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url(),
            'thumb' => $this->thumbUrl(),
            'width' => $this->width,
            'height' => $this->height,
            'name' => $this->original_name,
        ];
    }

    protected static function booted(): void
    {
        static::deleted(function (Media $media) {
            Storage::disk('public')->delete([$media->path, $media->thumb_path]);
        });
    }
}
