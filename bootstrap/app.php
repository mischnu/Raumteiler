<?php

use App\Http\Controllers\Admin\UpdateController;
use App\Http\Middleware\EnsureUserCanApprove;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireConfirmation;
use App\Http\Middleware\RunDailyTasks;
use App\Http\Middleware\SearchIndexing;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustConfiguredProxies;
use App\Installation\Webspace;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Echte Besucher-IP und HTTPS hinter einem Proxy (TRUSTED_PROXIES)
        $middleware->append(TrustConfiguredProxies::class); // nach Laravels TrustProxies (setzt die Liste sonst zurück)

        $middleware->web(append: [
            SecurityHeaders::class,
            SearchIndexing::class,
            EnsureUserIsActive::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            RunDailyTasks::class,
        ]);

        // Read by the updater, which runs without the app (App\Installation\Updater)
        $middleware->encryptCookies(except: [UpdateController::COOKIE]);

        $middleware->alias([
            'password.confirm' => RequireConfirmation::class,
            'admin' => EnsureUserIsAdmin::class,
            'approver' => EnsureUserCanApprove::class,
        ]);

        // Apple sendet den Login-Callback per Cross-Site-POST (form_post).
        // Schutz erfolgt dort über eine verschlüsselte Nonce (siehe SocialLoginController).
        $middleware->validateCsrfTokens(except: [
            'auth/apple/callback',
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

// Installed on a web host by the installer: data and web folder are outside of this version
if ($webspace = Webspace::ofRelease(dirname(__DIR__))) {
    $app->useEnvironmentPath($webspace->envPath());
    $app->useStoragePath($webspace->storagePath());
    $app->usePublicPath($webspace->webRoot);
}

return $app;
