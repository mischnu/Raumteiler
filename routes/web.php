<?php

use App\Http\Controllers\AboutController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\ClubController;
use App\Http\Controllers\Admin\DemoDataController;
use App\Http\Controllers\Admin\MailTemplateController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\PageController as AdminPageController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UpdateController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PublicController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
| Öffentlicher Bereich (ohne Anmeldung)
*/
Route::get('/', [PublicController::class, 'home'])->name('home');
Route::get('/belegung.json', [PublicController::class, 'events'])->middleware('throttle:public-api')->name('public.events');
Route::get('/feiertage.json', [PublicController::class, 'holidays'])->middleware('throttle:public-api')->name('public.holidays');
Route::get('/anfrage', [PublicController::class, 'requestForm'])->name('public.request');
Route::post('/anfrage', [PublicController::class, 'storeRequest'])->middleware('throttle:booking-requests')->name('public.request.store');
Route::get('/anfrage/danke', [PublicController::class, 'thanks'])->name('public.request.thanks');
Route::post('/preis', [PublicController::class, 'estimate'])->middleware('throttle:public-api')->name('public.estimate');
Route::get('/impressum', [PublicController::class, 'imprint'])->name('imprint');
Route::get('/raum/{slug}', [PageController::class, 'room'])->name('pages.room');
Route::get('/verein/{slug}', [PageController::class, 'club'])->name('pages.club');
Route::get('/seite/{slug}', [PageController::class, 'show'])->name('pages.show');
Route::get('/datenschutz', [PublicController::class, 'privacy'])->name('privacy');
Route::get('/ueber', [AboutController::class, 'show'])->name('about');
Route::get('/ueber/lizenzen.txt', [AboutController::class, 'licenses'])->name('about.licenses');

// Kalender-Abos (iCal) – ohne Sitzung, Kalender-Apps fragen regelmäßig ohne Cookies an
Route::middleware('throttle:public-api')
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class, EnsureUserIsActive::class, HandleInertiaRequests::class])
    ->group(function () {
        Route::get('/kalender.ics', [CalendarFeedController::class, 'public'])->name('feeds.public');
        Route::get('/kalender/{token}.ics', [CalendarFeedController::class, 'club'])->where('token', '[A-Za-z0-9]{40}')->name('feeds.club');
    });

/*
| Mitgliederbereich
*/
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('belegungsplan', [CalendarController::class, 'index'])->name('calendar');
    Route::get('belegungsplan/events', [CalendarController::class, 'events'])->name('calendar.events');

    Route::get('buchungen', [BookingController::class, 'index'])->name('bookings.index');
    Route::get('buchungen/neu', [BookingController::class, 'create'])->name('bookings.create');
    Route::post('buchungen', [BookingController::class, 'store'])->name('bookings.store');
    Route::post('buchungen/vorschau', [BookingController::class, 'preview'])->name('bookings.preview');
    Route::get('buchungen/{booking}/bearbeiten', [BookingController::class, 'edit'])->name('bookings.edit');
    Route::put('buchungen/{booking}', [BookingController::class, 'update'])->name('bookings.update');
    Route::post('buchungen/{booking}/stornieren', [BookingController::class, 'cancel'])->name('bookings.cancel');

    /*
    | Freigaben (Genehmiger und Admins)
    */
    Route::middleware('approver')->group(function () {
        Route::get('freigaben', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::post('freigaben/{booking}/freigeben', [ApprovalController::class, 'approve'])->name('approvals.approve');
        Route::post('freigaben/{booking}/ablehnen', [ApprovalController::class, 'reject'])->name('approvals.reject');
    });

    /*
    | Adminbereich
    */
    Route::middleware('admin')->group(function () {

        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('raeume', [RoomController::class, 'index'])->name('rooms.index');
            Route::post('raeume', [RoomController::class, 'store'])->name('rooms.store');
            Route::put('raeume/reihenfolge', [RoomController::class, 'reorder'])->name('rooms.reorder');
            Route::put('raeume/{room}', [RoomController::class, 'update'])->name('rooms.update');
            Route::delete('raeume/{room}', [RoomController::class, 'destroy'])->name('rooms.destroy');

            Route::get('vereine', [ClubController::class, 'index'])->name('clubs.index');
            Route::post('vereine', [ClubController::class, 'store'])->name('clubs.store');
            Route::put('vereine/reihenfolge', [ClubController::class, 'reorder'])->name('clubs.reorder');
            Route::put('vereine/{club}', [ClubController::class, 'update'])->name('clubs.update');
            Route::delete('vereine/{club}', [ClubController::class, 'destroy'])->name('clubs.destroy');

            Route::get('benutzer', [UserController::class, 'index'])->name('users.index');
            Route::post('benutzer/einladen', [UserController::class, 'invite'])->name('users.invite');
            Route::post('einladungen/{invitation}/erneut', [UserController::class, 'resendInvitation'])->name('invitations.resend');
            Route::delete('einladungen/{invitation}', [UserController::class, 'revokeInvitation'])->name('invitations.destroy');
            Route::put('benutzer/{user}', [UserController::class, 'update'])->name('users.update');
            Route::delete('benutzer/{user}', [UserController::class, 'destroy'])->name('users.destroy');

            Route::get('mail-vorlagen', [MailTemplateController::class, 'index'])->name('mail-templates.index');
            Route::get('mail-vorlagen/{key}', [MailTemplateController::class, 'edit'])->name('mail-templates.edit');
            Route::put('mail-vorlagen/{key}', [MailTemplateController::class, 'update'])->name('mail-templates.update');
            Route::delete('mail-vorlagen/{key}', [MailTemplateController::class, 'destroy'])->name('mail-templates.destroy');
            Route::post('mail-vorlagen/{key}/vorschau', [MailTemplateController::class, 'preview'])->name('mail-templates.preview');
            Route::post('mail-vorlagen/{key}/test', [MailTemplateController::class, 'test'])->middleware('throttle:10,1')->name('mail-templates.test');

            Route::get('seiten', [AdminPageController::class, 'index'])->name('pages.index');
            Route::post('seiten', [AdminPageController::class, 'store'])->name('pages.store');
            Route::post('seiten/markdown', [AdminPageController::class, 'markdown'])->name('pages.markdown');
            Route::get('seiten/{page}', [AdminPageController::class, 'edit'])->name('pages.edit');
            Route::put('seiten/{page}', [AdminPageController::class, 'update'])->name('pages.update');
            Route::delete('seiten/{page}', [AdminPageController::class, 'destroy'])->name('pages.destroy');

            Route::get('bilder', [MediaController::class, 'index'])->name('media.index');
            Route::post('bilder', [MediaController::class, 'store'])->middleware('throttle:30,1')->name('media.store');
            Route::delete('bilder/{media}', [MediaController::class, 'destroy'])->name('media.destroy');

            Route::get('einstellungen', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('einstellungen', [SettingsController::class, 'update'])->name('settings.update');
            Route::post('demo-daten', [DemoDataController::class, 'store'])->name('demo.store');
            Route::delete('demo-daten', [DemoDataController::class, 'destroy'])->name('demo.destroy');

            Route::get('updates', [UpdateController::class, 'index'])->name('updates.index');
            Route::post('updates/suchen', [UpdateController::class, 'check'])->middleware('throttle:10,1')->name('updates.check');
            Route::post('updates', [UpdateController::class, 'store'])->name('updates.store');

            Route::get('protokoll', ActivityLogController::class)->name('activity');
        });
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
