<?php

namespace App\Services;

use App\Models\Media;
use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Speichert hochgeladene Bilder web-tauglich:
 *  - richtet Handyfotos anhand der EXIF-Ausrichtung aus,
 *  - verkleinert auf max. 1920 px (Vorschau 640 px),
 *  - speichert neu als WebP (bzw. JPEG) – dabei gehen alle Metadaten
 *    inkl. Kameradaten und GPS-Position verloren (Datenschutz).
 *
 * Benötigt nur die PHP-Erweiterung GD.
 */
class MediaService
{
    public const MAX_SIZE = 1920;

    public const THUMB_SIZE = 640;

    public function store(UploadedFile $file, ?User $user = null): Media
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $source instanceof GdImage) {
            throw ValidationException::withMessages(['file' => 'Das Bild konnte nicht gelesen werden.']);
        }

        $source = $this->orient($source, $file);
        $webp = function_exists('imagewebp');
        $ext = $webp ? 'webp' : 'jpg';
        $base = 'media/'.now()->format('Y/m').'/'.Str::uuid();

        [$full, $width, $height] = $this->resize($source, self::MAX_SIZE);
        [$thumb] = $this->resize($source, self::THUMB_SIZE);

        $path = "{$base}.{$ext}";
        $thumbPath = "{$base}-thumb.{$ext}";
        $size = $this->save($full, $path, $webp, 82);
        $this->save($thumb, $thumbPath, $webp, 78);

        imagedestroy($source);

        return Media::query()->create([
            'path' => $path,
            'thumb_path' => $thumbPath,
            'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
            'width' => $width,
            'height' => $height,
            'size' => $size,
            'uploaded_by' => $user?->id,
        ]);
    }

    private function orient(GdImage $image, UploadedFile $file): GdImage
    {
        if (! function_exists('exif_read_data') || ! in_array($file->getMimeType(), ['image/jpeg', 'image/jpg'], true)) {
            return $image;
        }
        $orientation = (int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1);

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    /**
     * @return array{0: GdImage, 1: int, 2: int}
     */
    private function resize(GdImage $source, int $max): array
    {
        $w = imagesx($source);
        $h = imagesy($source);
        $scale = min(1, $max / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $target = imagecreatetruecolor($nw, $nh);
        // Transparenz (PNG) auf weißen Hintergrund setzen
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return [$target, $nw, $nh];
    }

    private function save(GdImage $image, string $path, bool $webp, int $quality): int
    {
        ob_start();
        $webp ? imagewebp($image, null, $quality) : imagejpeg($image, null, $quality);
        $data = (string) ob_get_clean();
        imagedestroy($image);

        Storage::disk('public')->put($path, $data);

        return strlen($data);
    }
}
