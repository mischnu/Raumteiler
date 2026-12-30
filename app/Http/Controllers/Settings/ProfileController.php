<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireConfirmation;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /** Bestätigungswort fürs Löschen ohne Passwort. */
    private const DELETE_WORDS = ['LÖSCHEN', 'LOESCHEN', 'LOSCHEN'];

    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'hasPassword' => $request->user()->hasPassword(),
            // Ohne Passwort: vor dem Löschen erst bestätigen (Passkey, Apple/Google)
            'deleteNeedsConfirmation' => ! $request->user()->hasPassword() && ! RequireConfirmation::isConfirmed($request),
        ]);
    }

    /**
     * Bestätigung fürs Löschen ohne Passwort: läuft über die Sicherheitsabfrage
     * (Middleware) und öffnet danach den Lösch-Dialog wieder.
     */
    public function confirmDelete(): RedirectResponse
    {
        return redirect()->route('profile.edit', ['loeschen' => 1]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        // Mit Passwort: das Passwort. Ohne Passwort: frische Bestätigung (Passkey, Apple/Google)
        // und „LÖSCHEN“ eintippen (auch „LOESCHEN“/„LOSCHEN“ für Tastaturen ohne Umlaute).
        if ($user->hasPassword()) {
            $request->validate(['password' => ['required', 'current_password']]);
        } else {
            if (! RequireConfirmation::isConfirmed($request)) {
                return redirect()->guest(route('password.confirm'));
            }
            if (! in_array(trim((string) $request->input('password')), self::DELETE_WORDS, true)) {
                throw ValidationException::withMessages(['password' => 'Bitte gib zur Bestätigung LÖSCHEN ein (in Großbuchstaben).']);
            }
        }

        if ($user->isAdmin() && User::query()->where('role', 'admin')->where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages([
                'password' => 'Du bist der letzte Admin. Bitte ernenne zuerst einen weiteren Admin.',
            ]);
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
