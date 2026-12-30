<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Media;
use App\Models\Page;
use App\Support\PageRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PageController extends Controller
{
    public function index(): Response
    {
        Page::home();
        $pages = Page::query()->with(['room:id,name,is_active,sort_order', 'club:id,name,sort_order', 'cover'])->orderBy('sort_order')->orderBy('title')->get();

        $present = fn (Page $p) => [
            'id' => $p->id,
            'type' => $p->type,
            'title' => $p->title,
            'slug' => $p->slug,
            'url' => $p->url(),
            'is_published' => $p->is_published,
            'show_in_menu' => $p->show_in_menu,
            'blocks_count' => count($p->blocks ?? []),
            'cover' => $p->cover?->thumbUrl(),
            'inactive_room' => $p->room && ! $p->room->is_active,
            'updated_at' => $p->updated_at?->toIso8601String(),
        ];

        return Inertia::render('admin/Pages', [
            'groups' => [
                ['title' => 'Startseite', 'type' => Page::TYPE_HOME, 'pages' => $pages->where('type', Page::TYPE_HOME)->map($present)->values()],
                ['title' => 'Räume', 'type' => Page::TYPE_ROOM, 'pages' => $pages->where('type', Page::TYPE_ROOM)->sortBy(fn (Page $p) => [$p->room?->sort_order, $p->title])->map($present)->values()],
                ['title' => 'Vereine', 'type' => Page::TYPE_CLUB, 'pages' => $pages->where('type', Page::TYPE_CLUB)->sortBy(fn (Page $p) => [$p->club?->sort_order, $p->title])->map($present)->values()],
                ['title' => 'Eigene Seiten', 'type' => Page::TYPE_CUSTOM, 'pages' => $pages->where('type', Page::TYPE_CUSTOM)->map($present)->values()],
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:120']]);
        $page = Page::query()->create([
            'type' => Page::TYPE_CUSTOM,
            'title' => $data['title'],
            'slug' => Page::uniqueSlug(Page::TYPE_CUSTOM, $data['title']),
            'is_published' => false,
            'show_in_menu' => true,
            'updated_by' => $request->user()->id,
        ]);
        ActivityLog::record('page.created', $page, ['titel' => $page->title]);

        return redirect()->route('admin.pages.edit', $page);
    }

    public function edit(Page $page): Response
    {
        $media = Media::query()->whereIn('id', $page->mediaIds())->get()->keyBy('id');

        return Inertia::render('admin/PageEdit', [
            'page' => [
                'id' => $page->id,
                'type' => $page->type,
                'title' => $page->title,
                'slug' => $page->slug,
                'intro' => $page->intro,
                'blocks' => $page->blocks ?? [],
                'cover_media_id' => $page->cover_media_id,
                'is_published' => $page->is_published,
                'show_in_menu' => $page->show_in_menu,
                'sort_order' => $page->sort_order,
                'url' => $page->url(),
                'context' => $page->room?->name ?? $page->club?->name,
            ],
            // Bereits verwendete Bilder für die Vorschau im Editor
            'media' => $media->map->toPublic()->values(),
        ]);
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        $custom = $page->type === Page::TYPE_CUSTOM;
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'slug' => [Rule::requiredIf($custom), 'nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('pages', 'slug')->where('type', $page->type)->ignore($page->id)],
            'intro' => ['nullable', 'string', 'max:1000'],
            'cover_media_id' => ['nullable', 'integer', Rule::exists('media', 'id')],
            'is_published' => ['boolean'],
            'show_in_menu' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'blocks' => ['present', 'array', 'max:60'],
            'blocks.*.type' => ['required', Rule::in(['text', 'image', 'gallery'])],
            'blocks.*.text' => ['nullable', 'string', 'max:20000'],
            'blocks.*.caption' => ['nullable', 'string', 'max:300'],
            'blocks.*.media_id' => ['nullable', 'required_if:blocks.*.type,image', 'integer', Rule::exists('media', 'id')],
            'blocks.*.media_ids' => ['nullable', 'required_if:blocks.*.type,gallery', 'array', 'max:80'],
            'blocks.*.media_ids.*' => ['integer', Rule::exists('media', 'id')],
        ], [
            'slug.regex' => 'Die Adresse darf nur Kleinbuchstaben, Ziffern und Bindestriche enthalten.',
            'blocks.*.media_id.required_if' => 'Bitte ein Bild auswählen.',
            'blocks.*.media_ids.required_if' => 'Bitte mindestens ein Bild für die Galerie auswählen.',
            'blocks.*.type.in' => 'Unbekannter Baustein.',
        ], ['slug' => 'Adresse', 'title' => 'Titel']);

        $blocks = collect($data['blocks'])->map(function (array $b, int $i) {
            $block = match ($b['type']) {
                'text' => ['type' => 'text', 'text' => (string) ($b['text'] ?? '')],
                'image' => ['type' => 'image', 'media_id' => $b['media_id'] ?? null, 'caption' => $b['caption'] ?? null],
                'gallery' => ['type' => 'gallery', 'media_ids' => array_values(array_map('intval', $b['media_ids'] ?? [])), 'caption' => $b['caption'] ?? null],
            };
            if ($block['type'] === 'image' && ! $block['media_id']) {
                throw ValidationException::withMessages(["blocks.{$i}.media_id" => 'Bitte ein Bild auswählen.']);
            }
            if ($block['type'] === 'gallery' && ! $block['media_ids']) {
                throw ValidationException::withMessages(["blocks.{$i}.media_ids" => 'Bitte mindestens ein Bild für die Galerie auswählen.']);
            }

            return $block;
        })->values()->all();

        $page->fill([
            'title' => $data['title'],
            'intro' => $data['intro'] ?? null,
            'cover_media_id' => $data['cover_media_id'] ?? null,
            'blocks' => $blocks,
            // Die Startseite ist immer sichtbar
            'is_published' => $page->type === Page::TYPE_HOME || $request->boolean('is_published'),
            'updated_by' => $request->user()->id,
        ]);
        if ($custom) {
            $page->fill([
                'slug' => $data['slug'],
                'show_in_menu' => $request->boolean('show_in_menu'),
                'sort_order' => $data['sort_order'] ?? 0,
            ]);
        }
        $page->save();
        ActivityLog::record('page.updated', $page, ['titel' => $page->title]);

        return back()->with('success', 'Seite gespeichert.');
    }

    public function destroy(Page $page): RedirectResponse
    {
        abort_unless($page->type === Page::TYPE_CUSTOM, 403, 'Nur eigene Seiten können gelöscht werden.');
        ActivityLog::record('page.deleted', null, ['titel' => $page->title]);
        $page->delete();

        return redirect()->route('admin.pages.index')->with('success', 'Seite gelöscht.');
    }

    /** Vorschau des Text-Bausteins im Editor. */
    public function markdown(Request $request): JsonResponse
    {
        $text = $request->validate(['text' => ['nullable', 'string', 'max:20000']])['text'] ?? '';

        return response()->json(['html' => PageRenderer::markdown($text)]);
    }
}
