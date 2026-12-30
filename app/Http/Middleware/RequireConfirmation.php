<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;

/**
 * „password.confirm“ mit einer Ausnahme: Ein Konto ganz ohne Anmeldeweg (z. B. Passkey bei der
 * Einladung abgebrochen) kann sich nicht bestätigen – es darf geschützte Bereiche öffnen, um
 * einen ersten Anmeldeweg einzurichten. Sonst wäre das eine Sackgasse.
 *
 * Bestätigen lässt sich mit Passwort, Passkey oder einer neuen Anmeldung über Apple/Google.
 */
class RequireConfirmation extends RequirePassword
{
    protected function shouldConfirmPassword($request, $passwordTimeoutSeconds = null)
    {
        return ! self::isConfirmed($request);
    }

    /** Wurde in dieser Sitzung kürzlich bestätigt – oder gibt es gar nichts zum Bestätigen? */
    public static function isConfirmed(Request $request): bool
    {
        if ($request->user() && ! $request->user()->hasLoginMethod()) {
            return true;
        }

        return time() - (int) $request->session()->get('auth.password_confirmed_at', 0) <= (int) config('auth.password_timeout', 10800);
    }
}
