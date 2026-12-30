<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Rooms', [
            'rooms' => Room::query()->ordered()->with('club:id,name,short_name')->withCount('bookings')->get(),
            'clubs' => Club::query()->ordered()->get(['id', 'name', 'short_name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $room = Room::query()->create($this->validated($request));
        ActivityLog::record('room.created', $room, ['name' => $room->name]);

        return back()->with('success', 'Raum angelegt.');
    }

    public function update(Request $request, Room $room): RedirectResponse
    {
        $room->update($this->validated($request));
        ActivityLog::record('room.updated', $room, ['name' => $room->name]);

        return back()->with('success', 'Raum gespeichert.');
    }

    /**
     * Neue Reihenfolge (Drag & Drop in der Verwaltung).
     */
    public function reorder(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct', Rule::exists('rooms', 'id')],
        ])['ids'];

        DB::transaction(function () use ($ids) {
            foreach ($ids as $i => $id) {
                Room::query()->whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });
        ActivityLog::record('room.reordered', null, ['anzahl' => count($ids)]);

        return back()->with('success', 'Reihenfolge gespeichert.');
    }

    public function destroy(Room $room): RedirectResponse
    {
        if ($room->bookings()->exists()) {
            $room->update(['is_active' => false]);

            return back()->with('success', 'Der Raum hat Buchungen und wurde deaktiviert statt gelöscht.');
        }

        ActivityLog::record('room.deleted', null, ['name' => $room->name]);
        $room->delete();

        return back()->with('success', 'Raum gelöscht.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'club_id' => ['nullable', 'integer', Rule::exists('clubs', 'id')],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'price_per_hour' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'price_per_day' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'is_active' => ['boolean'],
            'bookable_by_guests' => ['boolean'],
            'bookable_by_other_clubs' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]) + ['sort_order' => 0];

        // Gemeinsam genutzte Räume gehören keinem Verein – „andere Vereine“ gibt es dort nicht.
        if (($data['club_id'] ?? null) === null) {
            $data['bookable_by_other_clubs'] = true;
        }

        return $data;
    }
}
