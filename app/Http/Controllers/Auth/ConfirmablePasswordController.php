<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SocialProviders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ConfirmablePasswordController extends Controller
{
    /**
     * Show the confirm password page.
     */
    public function show(Request $request): Response
    {
        $user = $request->user();
        $intended = (string) $request->session()->get('url.intended', route('dashboard'));
        $next = parse_url($intended, PHP_URL_PATH) ?: '/dashboard';
        if ($query = parse_url($intended, PHP_URL_QUERY)) {
            $next .= '?'.$query;
        }

        // Bestätigen geht mit Passwort, Passkey oder einer neuen Anmeldung über Apple/Google.
        $linked = $user->socialAccounts()->pluck('provider')->all();

        return Inertia::render('auth/ConfirmPassword', [
            'hasPassword' => $user->hasPassword(),
            'hasPasskeys' => $user->passkeys()->exists(),
            'providers' => collect(SocialProviders::enabled())->whereIn('id', $linked)->values(),
            'next' => $next,
        ]);
    }

    /**
     * Confirm the user's password.
     */
    public function store(Request $request): RedirectResponse
    {
        if (! Auth::guard('web')->validate([
            'email' => $request->user()->email,
            'password' => $request->password,
        ])) {
            throw ValidationException::withMessages([
                'password' => __('auth.password'),
            ]);
        }

        $request->session()->put('auth.password_confirmed_at', time());

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
