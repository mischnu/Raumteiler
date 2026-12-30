<?php

namespace App\Http\Middleware;

use App\Installation\Updates;
use App\Models\Setting;
use App\Support\Approvals;
use App\Support\BookingPresenter;
use App\Support\DemoMode;
use App\Support\PageRenderer;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'houseName' => fn () => Setting::get('house_name'),
            'wholeHouseColor' => fn () => BookingPresenter::wholeHouseColor(),
            'severalClubs' => fn () => Approvals::severalClubs(),
            'demoMode' => fn () => DemoMode::active(),
            // Only for admins of installations that can update themselves: null = not possible here
            'updates' => fn () => $user?->isAdmin() && ($updates = app(Updates::class))->supported()
                ? ['available' => $updates->available()['version'] ?? null] : null,
            'menuPages' => fn () => PageRenderer::menu(),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'is_admin' => $user->isAdmin(),
                    'can_approve' => $user->canApprove(),
                    'club' => $user->club?->label(),
                    'email_verified_at' => $user->email_verified_at,
                ] : null,
            ],
            'counts' => fn () => $user ? [
                'pendingApprovals' => $user->canApprove() ? Approvals::pendingFor($user)->count() : 0,
            ] : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'status' => fn () => $request->session()->get('status'),
            ],
        ];
    }
}
