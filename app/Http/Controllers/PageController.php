<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Support\BookingPresenter;
use App\Support\PageRenderer;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Öffentliche Seiten: Raum-, Vereins- und eigene Seiten.
 * Unveröffentlichte Seiten sehen nur Admins (mit Hinweis).
 */
class PageController extends Controller
{
    public function room(Request $request, string $slug): Response
    {
        $page = $this->find($request, Page::TYPE_ROOM, $slug);
        $room = $page->room()->with('club')->firstOrFail();
        // Nicht für Gäste buchbare Räume sind nicht öffentlich – nur angemeldete Mitglieder sehen die Seite.
        abort_unless($room->bookable_by_guests || $request->user(), 404);

        return Inertia::render('public/RoomPage', [
            'page' => PageRenderer::render($page),
            'room' => [
                'id' => $room->id,
                'name' => $room->name,
                'capacity' => $room->capacity,
                'color' => $room->color,
                'price_per_hour' => $room->price_per_hour,
                'price_per_day' => $room->price_per_day,
                'club' => $room->club ? ['name' => $room->club->name, 'url' => $room->club->page?->is_published ? $room->club->page->url() : null] : null,
                'is_active' => $room->is_active,
                'bookable_by_guests' => $room->bookable_by_guests,
            ],
        ]);
    }

    public function club(Request $request, string $slug): Response
    {
        $page = $this->find($request, Page::TYPE_CLUB, $slug);
        // Gäste sehen nur Räume, die sie auch anfragen dürfen; angemeldete Mitglieder alle.
        $member = $request->user() !== null;
        $club = $page->club()->with(['rooms' => fn ($q) => $q->active()->ordered()->with('page')
            ->when(! $member, fn ($r) => $r->guestBookable())])->firstOrFail();

        return Inertia::render('public/ClubPage', [
            'page' => PageRenderer::render($page),
            'club' => [
                'name' => $club->name,
                'color' => $club->color,
                'rooms' => $club->rooms->map(fn ($r) => [
                    'name' => $r->name,
                    'color' => $r->color,
                    'url' => $r->page?->is_published ? $r->page->url() : null,
                ]),
            ],
            'sharedRooms' => ($member ? BookingPresenter::rooms(false) : BookingPresenter::publicRooms(false))->whereNull('club')->values(),
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        return Inertia::render('public/ContentPage', [
            'page' => PageRenderer::render($this->find($request, Page::TYPE_CUSTOM, $slug)),
        ]);
    }

    private function find(Request $request, string $type, string $slug): Page
    {
        $page = Page::query()->where('type', $type)->where('slug', $slug)->firstOrFail();
        abort_unless($page->is_published || $request->user()?->isAdmin(), 404);

        return $page;
    }
}
