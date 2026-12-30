<?php

namespace App\Support;

use App\Models\Media;
use App\Models\Page;
use Illuminate\Support\Str;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;

/**
 * Bereitet Seiten-Bausteine für die Anzeige auf.
 * Text ist Markdown; eingebettetes HTML wird entfernt und unsichere Links werden
 * nicht verlinkt – die Ausgabe ist daher sicher für v-html.
 */
class PageRenderer
{
    /**
     * @return array<string, mixed>
     */
    public static function render(Page $page): array
    {
        $media = Media::query()->whereIn('id', $page->mediaIds())->get()->keyBy('id');

        $blocks = collect($page->blocks ?? [])->map(function (array $b) use ($media) {
            return match ($b['type'] ?? null) {
                'text' => ['type' => 'text', 'html' => self::markdown($b['text'] ?? '')],
                'image' => ($m = $media->get($b['media_id'] ?? 0))
                    ? ['type' => 'image', 'image' => $m->toPublic(), 'caption' => $b['caption'] ?? null]
                    : null,
                'gallery' => ($items = collect($b['media_ids'] ?? [])->map(fn ($id) => $media->get($id)?->toPublic())->filter()->values())->isNotEmpty()
                    ? ['type' => 'gallery', 'images' => $items->all(), 'caption' => $b['caption'] ?? null]
                    : null,
                default => null,
            };
        })->filter()->values();

        return [
            'id' => $page->id,
            'type' => $page->type,
            'title' => $page->title,
            'intro' => $page->intro,
            'cover' => $page->cover_media_id ? $media->get($page->cover_media_id)?->toPublic() : null,
            'blocks' => $blocks->all(),
            'is_published' => $page->is_published,
            'url' => $page->url(),
        ];
    }

    public static function markdown(string $text): string
    {
        return Str::markdown($text, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
            // Links auf andere Websites öffnen in einem neuen Tab (mit noopener/noreferrer),
            // Links innerhalb von Raumteiler bleiben im selben Tab.
            'external_link' => [
                'internal_hosts' => array_values(array_filter([parse_url((string) config('app.url'), PHP_URL_HOST)])),
                'open_in_new_window' => true,
                'noopener' => 'external',
                'noreferrer' => 'external',
                'nofollow' => '',
            ],
        ], [new ExternalLinkExtension]);
    }

    /**
     * Veröffentlichte eigene Seiten für das Menü der öffentlichen Seiten.
     *
     * @return list<array{title: string, url: string}>
     */
    public static function menu(): array
    {
        return Page::query()->published()->where('type', Page::TYPE_CUSTOM)->where('show_in_menu', true)
            ->orderBy('sort_order')->orderBy('title')->get()
            ->map(fn (Page $p) => ['title' => $p->title, 'url' => $p->url()])->all();
    }
}
