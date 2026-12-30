<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\KeepLastLoginMethod;
use App\Models\ActivityLog;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\SocialProviders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\Cookie;
use Throwable;

/**
 * Anmeldung über Apple, Google und Microsoft.
 *
 * Neue Konten entstehen nur über eine Einladung – auch hier: Wer den Einladungslink
 * öffnet, kann „Mit Apple/Google fortfahren“ wählen; das Konto behält die
 * Einladungsadresse, auch wenn der Anbieter eine andere E-Mail liefert.
 * Sonst wird ein externes Konto in den Einstellungen verknüpft oder – nur bei
 * Google und Apple mit verifizierter E-Mail – über die gleiche Adresse zugeordnet.
 *
 * Eine Anmeldung hier gilt als frische Bestätigung (wie die Passwort-Abfrage),
 * damit auch Konten ohne Passwort geschützte Bereiche öffnen können.
 */
class SocialLoginController extends Controller
{
    private const LINK_COOKIE = 'raumteiler_social_link';

    private const INVITE_COOKIE = 'raumteiler_social_invite';

    private const NEXT_COOKIE = 'raumteiler_social_next';

    /** Anbieter, deren E-Mail-Adressen verlässlich verifiziert sind. */
    private const TRUSTED_EMAIL = ['google', 'apple'];

    public function redirect(Request $request, string $provider): RedirectResponse
    {
        abort_unless(SocialProviders::isEnabled($provider), 404);

        // Cookies statt Session, weil Apple per Cross-Site-POST zurückkehrt (Sitzungs-Cookie fehlt dann).
        $cookies = [];
        if ($request->boolean('link') && $request->user()) {
            $cookies[] = $this->cookie($request, self::LINK_COOKIE, $request->user()->id.'|'.$provider.'|'.(time() + 600), $provider);
        }
        if ($request->filled('invitation') && ! $request->user()) {
            $name = mb_substr(trim((string) $request->query('name')), 0, 120);
            $cookies[] = $this->cookie($request, self::INVITE_COOKIE, json_encode([
                'token' => (string) $request->query('invitation'), 'provider' => $provider, 'name' => $name, 'expires' => time() + 600,
            ]), $provider);
        }
        $next = (string) $request->query('next');
        if (str_starts_with($next, '/') && ! str_starts_with($next, '//')) {
            $cookies[] = $this->cookie($request, self::NEXT_COOKIE, $next, $provider);
        }

        $response = $this->driver($provider)->redirect();
        foreach ($cookies as $cookie) {
            $response->withCookie($cookie);
        }

        return $response;
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless(SocialProviders::isEnabled($provider), 404);

        try {
            $social = $this->driver($provider)->user();
        } catch (Throwable $e) {
            Log::info("Social login ({$provider}) fehlgeschlagen: ".$e->getMessage());

            return redirect()->route('login')->with('status', 'Die Anmeldung wurde abgebrochen oder ist fehlgeschlagen.');
        }

        $label = SocialProviders::LABELS[$provider];
        $linkUser = $this->linkIntent($request, $provider);
        $account = SocialAccount::query()->where('provider', $provider)->where('provider_id', $social->getId())->first();

        // 0) Einladung annehmen mit Apple/Google
        if ($invite = $this->inviteIntent($request, $provider)) {
            return $this->acceptInvitation($request, $invite, $provider, $social, $account);
        }

        // 1) Verknüpfen aus den Einstellungen
        if ($linkUser) {
            if ($account && $account->user_id !== $linkUser->id) {
                return $this->finish($linkUser, 'Dieses '.$label.'-Konto ist bereits mit einem anderen Benutzer verknüpft.', true);
            }
            $this->link($linkUser, $provider, $social);

            return $this->finish($linkUser, "{$label}-Konto verknüpft.", true);
        }

        // 2) Bereits verknüpft
        if ($account) {
            return $this->login($request, $account->user);
        }

        // 3) Automatische Zuordnung über verifizierte E-Mail
        if (in_array($provider, self::TRUSTED_EMAIL, true) && $this->emailVerified($provider, $social) && $social->getEmail()) {
            $user = User::query()->where('email', $social->getEmail())->first();
            if ($user && $user->is_active) {
                $this->link($user, $provider, $social);

                return $this->login($request, $user);
            }
        }

        return redirect()->route('login')->with('status',
            "Mit diesem {$label}-Konto ist kein Zugang verknüpft. Bitte melde dich mit E-Mail und Passwort an und verknüpfe {$label} unter Einstellungen → Sicherheit.");
    }

    public function unlink(Request $request, string $provider): RedirectResponse
    {
        $counts = SocialProviders::isEnabled($provider) && $request->user()->socialAccounts()->where('provider', $provider)->exists();
        if ($counts && $request->user()->loginMethodCount() <= 1) {
            return back()->withErrors(['login_methods' => KeepLastLoginMethod::MESSAGE]);
        }

        $request->user()->socialAccounts()->where('provider', $provider)->delete();
        ActivityLog::record('social.unlinked', $request->user(), ['provider' => $provider]);

        return back()->with('success', (SocialProviders::LABELS[$provider] ?? $provider).'-Verknüpfung entfernt.');
    }

    private function driver(string $provider)
    {
        $driver = Socialite::driver($provider);

        return match ($provider) {
            'apple' => $driver->stateless()->cookieNonce()->scopes(['name', 'email']),
            'google' => $driver->scopes(['openid', 'email'])->with(['prompt' => 'select_account']),
            'microsoft' => $driver->scopes(['openid', 'email'])->with(['prompt' => 'select_account']),
            default => $driver,
        };
    }

    private function emailVerified(string $provider, SocialiteUser $social): bool
    {
        $raw = $social->getRaw();
        $flag = $raw['email_verified'] ?? $raw['verified_email'] ?? false;

        return $flag === true || $flag === 'true' || $flag === 1 || $flag === '1';
    }

    private function link(User $user, string $provider, SocialiteUser $social): void
    {
        SocialAccount::query()->updateOrCreate(
            ['user_id' => $user->id, 'provider' => $provider],
            ['provider_id' => $social->getId(), 'email' => $social->getEmail()],
        );
        ActivityLog::record('social.linked', $user, ['provider' => $provider]);
    }

    private function linkIntent(Request $request, string $provider): ?User
    {
        $value = $request->cookie(self::LINK_COOKIE);
        if (! is_string($value)) {
            return null;
        }
        [$userId, $p, $expires] = array_pad(explode('|', $value), 3, null);
        if ($p !== $provider || (int) $expires < time()) {
            return null;
        }
        $user = User::query()->find((int) $userId);

        return $user?->is_active ? $user : null;
    }

    private function login(Request $request, User $user): RedirectResponse
    {
        if (! $user->is_active) {
            return redirect()->route('login')->with('status', 'Dein Konto ist deaktiviert.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->passwordConfirmed();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        $next = $request->cookie(self::NEXT_COOKIE);
        $redirect = is_string($next) && str_starts_with($next, '/') && ! str_starts_with($next, '//')
            ? redirect($next)
            : redirect()->intended(route('dashboard'));

        return $redirect->withoutCookie(self::LINK_COOKIE)->withoutCookie(self::NEXT_COOKIE);
    }

    /**
     * @param  array{token: string, name: string}  $invite
     */
    private function acceptInvitation(Request $request, array $invite, string $provider, SocialiteUser $social, ?SocialAccount $account): RedirectResponse
    {
        $label = SocialProviders::LABELS[$provider];
        $back = fn (string $message) => redirect()->route('invitation.show', $invite['token'])
            ->withErrors(['social' => $message])->withoutCookie(self::INVITE_COOKIE);

        if ($account) {
            return $back("Dieses {$label}-Konto ist bereits mit einem anderen Zugang verknüpft. Bitte wähle eine andere Möglichkeit.");
        }

        $name = $invite['name'] !== '' ? $invite['name'] : (string) ($social->getName() ?: '');
        try {
            $user = InvitationController::createUser($request, $invite['token'], $name !== '' ? $name : 'Neues Mitglied', null, 'social');
        } catch (ValidationException $e) {
            return $back((string) collect($e->errors())->flatten()->first());
        }
        $this->link($user, $provider, $social);

        return redirect()->route('dashboard')
            ->with('success', "Willkommen! Du meldest dich künftig mit {$label} an.")
            ->withoutCookie(self::INVITE_COOKIE);
    }

    /**
     * @return array{token: string, name: string}|null
     */
    private function inviteIntent(Request $request, string $provider): ?array
    {
        $data = json_decode((string) $request->cookie(self::INVITE_COOKIE), true);
        if (! is_array($data) || ($data['provider'] ?? null) !== $provider || (int) ($data['expires'] ?? 0) < time() || ! is_string($data['token'] ?? null)) {
            return null;
        }

        return ['token' => $data['token'], 'name' => (string) ($data['name'] ?? '')];
    }

    private function cookie(Request $request, string $name, string $value, string $provider): Cookie
    {
        return cookie($name, $value, 10, '/', null, $request->isSecure(), true, false, $provider === 'apple' ? 'none' : 'lax');
    }

    private function finish(User $user, string $message, bool $ensureLogin): RedirectResponse
    {
        if ($ensureLogin && ! Auth::check()) {
            Auth::login($user);
            request()->session()->regenerate();
        }

        return redirect()->route('security.edit')->with('success', $message)->withoutCookie(self::LINK_COOKIE);
    }
}
