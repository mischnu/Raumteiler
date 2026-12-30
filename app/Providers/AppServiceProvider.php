<?php

namespace App\Providers;

use App\Installation\Updates;
use App\Installation\Webspace;
use App\Mail\MailTemplates;
use App\Models\User;
use App\Support\DemoMode;
use App\Support\InformalTranslationLoader;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\FileLoader;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Passkeys;
use SocialiteProviders\Apple\Provider;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Updates::class, fn () => new Updates(Webspace::ofRelease(base_path())));

        // du-Texte (lang/de-informal) über den deutschen Paket-Texten (lang/de) – auch für JSON
        $this->app->extend('translation.loader', function (FileLoader $loader, $app) {
            $informal = new InformalTranslationLoader($app['files'], $loader->paths());
            foreach ($loader->jsonPaths() as $path) {
                $informal->addJsonPath($path);
            }
            foreach ($loader->namespaces() as $namespace => $hint) {
                $informal->addNamespace($namespace, $hint);
            }

            return $informal;
        });
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        CarbonImmutable::setLocale('de');

        // Links immer per HTTPS, sobald die App unter einer https-Adresse läuft – unabhängig
        // vom Modus. So stimmen URLs auch hinter einem Proxy, und eine Testinstallation ohne
        // HTTPS (APP_URL=http://…) bekommt keine kaputten https-Links.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->mixedCase()->numbers()->uncompromised()
            : Password::min(8));

        Gate::define('admin', fn (User $user) => $user->isAdmin());

        RateLimiter::for('booking-requests', fn (Request $request) => [
            Limit::perHour(5)->by($request->ip()),
            Limit::perDay(20)->by($request->ip()),
        ]);
        RateLimiter::for('public-api', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));

        Passkeys::authorizeLoginUsing(function (Request $request, $user) {
            if (! $user->is_active) {
                throw ValidationException::withMessages(['credential' => ['Dieses Konto ist deaktiviert.']]);
            }
            $user->forceFill(['last_login_at' => now()])->saveQuietly();

            return true;
        });

        // System-Mails (Laravel) ebenfalls aus den bearbeitbaren Vorlagen
        ResetPassword::toMailUsing(fn ($user, string $token) => MailTemplates::message('password_reset', [
            'name' => (string) str($user->name)->before(' '),
            'gueltig_minuten' => (string) config('auth.passwords.users.expire', 60),
        ], route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()])));

        VerifyEmail::toMailUsing(fn ($user, string $url) => MailTemplates::message('verify_email', [
            'name' => (string) str($user->name)->before(' '),
        ], $url));

        Event::listen(MessageSending::class, [DemoMode::class, 'filterMail']);

        Event::listen(function (SocialiteWasCalled $event) {
            $event->extendSocialite('apple', Provider::class);
            $event->extendSocialite('microsoft', \SocialiteProviders\Microsoft\Provider::class);
        });
    }
}
