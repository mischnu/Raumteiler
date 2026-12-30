<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Club;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClubController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Clubs', [
            'clubs' => Club::query()
                ->withCount(['users', 'rooms'])
                ->withCount(['users as approvers_count' => fn ($q) => $q->where('role', 'approver')->where('is_active', true)])
                ->ordered()
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $club = Club::query()->create($this->validated($request));
        ActivityLog::record('club.created', $club, ['name' => $club->name]);

        return back()->with('success', 'Verein angelegt.');
    }

    public function update(Request $request, Club $club): RedirectResponse
    {
        $club->update($this->validated($request, $club));
        ActivityLog::record('club.updated', $club, ['name' => $club->name]);

        return back()->with('success', 'Verein gespeichert.');
    }

    /**
     * Neue Reihenfolge (Drag & Drop in der Verwaltung).
     */
    public function reorder(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct', Rule::exists('clubs', 'id')],
        ])['ids'];

        DB::transaction(function () use ($ids) {
            foreach ($ids as $i => $id) {
                Club::query()->whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });
        ActivityLog::record('club.reordered', null, ['anzahl' => count($ids)]);

        return back()->with('success', 'Reihenfolge gespeichert.');
    }

    public function destroy(Club $club): RedirectResponse
    {
        if ($club->users()->exists() || $club->rooms()->exists()) {
            throw ValidationException::withMessages([
                'club' => 'Dem Verein sind noch Benutzer oder Räume zugeordnet. Bitte diese zuerst einem anderen Verein zuweisen.',
            ]);
        }

        ActivityLog::record('club.deleted', null, ['name' => $club->name]);
        $club->delete();

        return back()->with('success', 'Verein gelöscht.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Club $club = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('clubs', 'name')->ignore($club?->id)],
            'short_name' => ['nullable', 'string', 'max:30'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
    }
}
