<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Media;
use App\Models\Page;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Mediathek (JSON, für den Bild-Auswahldialog im Seiten-Editor).
 */
class MediaController extends Controller
{
    public function index(): JsonResponse
    {
        $usage = $this->usage();

        return response()->json(
            Media::query()->latest('id')->limit(500)->get()
                ->map(fn (Media $m) => [...$m->toPublic(), 'used' => $usage[$m->id] ?? 0, 'size' => $m->size])
        );
    }

    public function store(Request $request, MediaService $media): JsonResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'max:20'],
            'files.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:15360'],
        ], [
            'files.*.mimes' => 'Erlaubt sind JPG-, PNG- und WebP-Bilder.',
            'files.*.max' => 'Ein Bild darf höchstens 15 MB groß sein.',
        ]);

        $stored = collect($request->file('files'))->map(fn ($file) => $media->store($file, $request->user()));
        ActivityLog::record('media.uploaded', null, ['anzahl' => $stored->count()]);

        return response()->json($stored->map->toPublic()->values(), 201);
    }

    public function destroy(Media $media): JsonResponse
    {
        $used = $this->usage()[$media->id] ?? 0;
        if ($used > 0) {
            throw ValidationException::withMessages(['media' => "Das Bild wird noch auf {$used} Seite(n) verwendet."]);
        }
        $media->delete();

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array<int, int> Anzahl Seiten je Bild
     */
    private function usage(): array
    {
        $count = [];
        foreach (Page::query()->get() as $page) {
            foreach ($page->mediaIds() as $id) {
                $count[$id] = ($count[$id] ?? 0) + 1;
            }
        }

        return $count;
    }
}
