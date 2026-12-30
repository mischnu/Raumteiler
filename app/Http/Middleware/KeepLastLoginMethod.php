<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verhindert, dass jemand seinen letzten Anmeldeweg löscht (hier: den letzten Passkey).
 * Hängt an den Passkey-Verwaltungsrouten (config/passkeys.php) und greift nur beim Löschen.
 */
class KeepLastLoginMethod
{
    public const MESSAGE = 'Das ist dein letzter Anmeldeweg. Richte zuerst einen weiteren ein (Passwort, Passkey oder Apple/Google), bevor du diesen entfernst.';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('passkey.destroy') && $request->user()?->loginMethodCount() <= 1) {
            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => self::MESSAGE, 'errors' => ['login_methods' => [self::MESSAGE]]], 422)
                : back()->withErrors(['login_methods' => self::MESSAGE]);
        }

        return $next($request);
    }
}
