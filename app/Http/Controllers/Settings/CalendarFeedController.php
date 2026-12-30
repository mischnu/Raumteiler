<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Einstellungen → Kalender-Abo: Links zum öffentlichen Feed und zu den Vereinsfeeds.
 * Mitglieder sehen den Feed ihres Vereins, Admins alle Vereinsfeeds.
 */
class CalendarFeedController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $clubs = $user->isAdmin()
            ? Club::query()->ordered()->get()
            : Club::query()->whereKey($user->club_id)->get();

        return Inertia::render('settings/Calendar', [
            'publicUrl' => route('feeds.public'),
            'clubs' => $clubs->map(fn (Club $club) => [
                'id' => $club->id,
                'name' => $club->name,
                'label' => $club->label(),
                'url' => route('feeds.club', $club->feed_token),
                'can_regenerate' => self::canRegenerate($user, $club),
            ])->values(),
        ]);
    }

    public function regenerate(Request $request, Club $club): RedirectResponse
    {
        abort_unless(self::canRegenerate($request->user(), $club), 403);

        $club->regenerateFeedToken();
        ActivityLog::record('club.feed_regenerated', $club, ['club' => $club->name]);

        return back()->with('success', "Kalender-Link für {$club->label()} zurückgesetzt. Der alte Link funktioniert nicht mehr.");
    }

    private static function canRegenerate(User $user, Club $club): bool
    {
        return $user->isAdmin() || ($user->isApprover() && $user->club_id === $club->id);
    }
}
