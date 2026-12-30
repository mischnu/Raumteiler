<?php

namespace App\Console\Commands;

use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Löscht Bilddateien unter storage/app/public/media, zu denen es keinen Eintrag
 * in der Mediathek mehr gibt (z. B. nach dem Zurücksetzen der Datenbank oder
 * einem abgebrochenen Upload). Bilder der Mediathek selbst bleiben unangetastet –
 * auch wenn sie gerade auf keiner Seite verwendet werden.
 */
class PruneMedia extends Command
{
    protected $signature = 'raumteiler:prune-media
        {--dry-run : Nur anzeigen, was gelöscht würde}
        {--min-age=24 : Nur Dateien, die älter als so viele Stunden sind (schützt laufende Uploads)}';

    protected $description = 'Löscht Bilddateien ohne Eintrag in der Mediathek';

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subHours(max(0, (int) $this->option('min-age')))->getTimestamp();

        $known = Media::query()->get(['path', 'thumb_path'])
            ->flatMap(fn (Media $m) => [$m->path, $m->thumb_path])
            ->flip();

        $orphans = collect($disk->allFiles('media'))
            ->reject(fn (string $file) => $known->has($file) || str_starts_with(basename($file), '.'))
            ->filter(fn (string $file) => $disk->lastModified($file) <= $cutoff)
            ->values();

        $bytes = $orphans->sum(fn (string $file) => $disk->size($file));

        if ($dryRun) {
            $orphans->each(fn (string $file) => $this->line("  {$file}"));
            $this->info("Würde {$orphans->count()} Dateien löschen (".$this->human($bytes).').');

            return self::SUCCESS;
        }

        $disk->delete($orphans->all());

        // Leere Monatsordner entfernen
        foreach (collect($disk->allDirectories('media'))->sortByDesc(fn (string $dir) => strlen($dir)) as $dir) {
            if ($disk->files($dir) === [] && $disk->directories($dir) === []) {
                $disk->deleteDirectory($dir);
            }
        }

        $this->info("Verwaiste Bilddateien gelöscht: {$orphans->count()} (".$this->human($bytes).')');

        return self::SUCCESS;
    }

    private function human(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : round($bytes / 1024).' KB';
    }
}
