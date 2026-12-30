<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\SocialProviders;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SecurityController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/Security', [
            'passkeys' => $user->passkeys()->latest()->get()->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'created_at' => $p->created_at?->toIso8601String(),
                'last_used_at' => $p->last_used_at?->toIso8601String(),
            ]),
            'providers' => SocialProviders::enabled(),
            'hasPassword' => $user->hasPassword(),
            'linked' => $user->socialAccounts()->get(['provider', 'email', 'created_at']),
        ]);
    }
}
