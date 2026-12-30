<?php

namespace Tests\Feature;

use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PruneMediaTest extends TestCase
{
    use RefreshDatabase;

    private function file(string $path, int $hoursOld): void
    {
        Storage::disk('public')->put($path, 'x');
        touch(Storage::disk('public')->path($path), now()->subHours($hoursOld)->getTimestamp());
    }

    public function test_only_old_files_without_media_entry_are_deleted(): void
    {
        $disk = Storage::fake('public');
        Media::query()->create(['path' => 'media/2026/10/a.webp', 'thumb_path' => 'media/2026/10/a-thumb.webp', 'original_name' => 'a.jpg', 'width' => 1, 'height' => 1, 'size' => 1]);
        $this->file('media/2026/10/a.webp', 100);
        $this->file('media/2026/10/a-thumb.webp', 100);
        $this->file('media/2026/10/orphan.webp', 100);
        $this->file('media/2026/09/old-orphan.webp', 100);
        $this->file('media/2026/11/fresh-upload.webp', 1);
        $this->file('other/keep.txt', 100);

        $this->artisan('raumteiler:prune-media --dry-run')->expectsOutputToContain('Würde 2 Dateien löschen')->assertSuccessful();
        $disk->assertExists('media/2026/10/orphan.webp');

        $this->artisan('raumteiler:prune-media')->expectsOutputToContain('gelöscht: 2')->assertSuccessful();

        $disk->assertExists(['media/2026/10/a.webp', 'media/2026/10/a-thumb.webp', 'media/2026/11/fresh-upload.webp', 'other/keep.txt']);
        $disk->assertMissing(['media/2026/10/orphan.webp', 'media/2026/09/old-orphan.webp']);
        $this->assertFalse($disk->directoryExists('media/2026/09'), 'Leerer Ordner sollte entfernt werden');
    }

    public function test_command_is_scheduled(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('raumteiler:prune-media')->assertSuccessful();
    }
}
