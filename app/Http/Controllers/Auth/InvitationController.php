<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Invitation;
use App\Models\User;
use App\Support\SocialProviders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Einladung annehmen – mit Passwort, mit Passkey oder über Apple/Google (siehe SocialLoginController).
 * Die E-Mail-Adresse des Kontos ist immer die der Einladung: Wer den Link öffnet, hat sie bewiesen.
 */
class InvitationController extends Controller
{
    public function show(string $token): Response|RedirectResponse
    {
        $invitation = Invitation::findByToken($token);

        if (! $invitation) {
            return redirect()->route('login')->with('status', 'Die Einladung ist ungültig oder abgelaufen. Bitte wende dich an einen Admin.');
        }

        return Inertia::render('auth/AcceptInvitation', [
            'token' => $token,
            'name' => $invitation->name,
            'email' => $invitation->email,
            'providers' => SocialProviders::enabled(),
        ]);
    }

    /** Mit Passwort (bisheriger Weg). */
    public function accept(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        self::createUser($request, $token, $data['name'], $data['password']);

        return redirect()->route('dashboard')->with('success', 'Willkommen! Unter Einstellungen → Sicherheit kannst du zusätzlich einen Passkey einrichten.');
    }

    /**
     * Ohne Passwort: legt das Konto an und meldet an; den Passkey registriert der Browser direkt danach.
     * Klappt das nicht, bleibt die Sicherheitsseite – und notfalls „Passwort vergessen?“.
     */
    public function acceptWithPasskey(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        self::createUser($request, $token, $data['name'], null);

        return response()->json(['ok' => true]);
    }

    /**
     * Legt das eingeladene Konto an, nimmt die Einladung an und meldet an.
     * Gilt als frische Anmeldung: Passkeys lassen sich sofort einrichten.
     *
     * @throws ValidationException
     */
    public static function createUser(Request $request, string $token, string $name, ?string $password, string $errorKey = 'password'): User
    {
        $user = DB::transaction(function () use ($token, $name, $password, $errorKey) {
            $invitation = Invitation::findByToken($token);
            if (! $invitation) {
                throw ValidationException::withMessages([$errorKey => 'Die Einladung ist ungültig oder abgelaufen.']);
            }
            if (User::query()->where('email', $invitation->email)->exists()) {
                throw ValidationException::withMessages([$errorKey => 'Für diese E-Mail-Adresse existiert bereits ein Konto.']);
            }

            $user = new User(['name' => $name, 'email' => $invitation->email]);
            $user->forceFill([
                'password' => $password, // null = ohne Passwort (Passkey oder Apple/Google)
                'role' => $invitation->role,
                'club_id' => $invitation->club_id,
                'email_verified_at' => now(),
                'last_login_at' => now(),
            ])->save();

            $invitation->update(['accepted_at' => now()]);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->passwordConfirmed();
        ActivityLog::record('invitation.accepted', $user, ['email' => $user->email, 'mit' => $password === null ? 'ohne Passwort' : 'Passwort']);

        return $user;
    }
}
