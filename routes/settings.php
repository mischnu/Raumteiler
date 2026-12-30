<?php

use App\Http\Controllers\Settings\CalendarFeedController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('settings/profile/loeschen', [ProfileController::class, 'confirmDelete'])->middleware('password.confirm')->name('profile.confirm-delete');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');
    Route::delete('settings/password', [PasswordController::class, 'destroy'])->middleware('password.confirm')->name('password.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware('password.confirm')
        ->name('security.edit');

    Route::get('settings/calendar', [CalendarFeedController::class, 'edit'])->name('calendar-feeds.edit');
    Route::post('settings/calendar/{club}/regenerate', [CalendarFeedController::class, 'regenerate'])->name('calendar-feeds.regenerate');

    Route::get('settings/appearance', function () {
        return Inertia::render('settings/Appearance');
    })->name('appearance');
});
