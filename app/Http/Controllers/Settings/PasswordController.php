<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Middleware\KeepLastLoginMethod;
use App\Http\Middleware\RequireConfirmation;
use App\Models\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Das Passwort wird unter „Sicherheit & Passkeys“ verwaltet – alte Adresse leitet dorthin.
     */
    public function edit(): RedirectResponse
    {
        return redirect()->route('security.edit');
    }

    /**
     * Passwort entfernen – nur, wenn noch ein anderer Anmeldeweg bleibt (Passkey, Apple/Google).
     * „Passwort vergessen?“ bleibt als Notausgang über die E-Mail-Adresse bestehen.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user->hasPassword()) {
            return back();
        }
        if ($user->loginMethodCount() <= 1) {
            return back()->withErrors(['login_methods' => KeepLastLoginMethod::MESSAGE]);
        }

        $user->forceFill(['password' => null])->save();
        ActivityLog::record('password.removed', $user);

        return back()->with('success', 'Passwort entfernt. Du meldest dich jetzt mit Passkey oder Apple/Google an.');
    }

    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $hasPassword = $request->user()->hasPassword();
        abort_if(! $hasPassword && ! RequireConfirmation::isConfirmed($request), 423, 'Bitte bestätige dich zuerst erneut.');

        $validated = $request->validate([
            'current_password' => $hasPassword ? ['required', 'current_password'] : ['nullable'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', $hasPassword ? 'Passwort geändert.' : 'Passwort festgelegt. Du kannst dich jetzt auch mit E-Mail und Passwort anmelden.');
    }
}
