<?php

use App\Http\Controllers\Settings\AccountPushController;
use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\AppStatusController;
use App\Http\Controllers\Settings\CalendarFeedSettingsController;
use App\Http\Controllers\Settings\ProblemReportController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('settings', function () {
        return redirect('/settings/profile');
    });

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');

    Route::get('settings/problema', [ProblemReportController::class, 'create'])->name('problem-reports.create');
    Route::post('settings/problema', [ProblemReportController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('problem-reports.store');
    Route::patch('settings/problema/{report}', [ProblemReportController::class, 'resolve'])
        ->whereNumber('report')
        ->name('problem-reports.resolve');

    Route::get('settings/calendario', [CalendarFeedSettingsController::class, 'edit'])->name('calendar-feed.edit');
    Route::post('settings/calendario', [CalendarFeedSettingsController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('calendar-feed.store');
    Route::delete('settings/calendario', [CalendarFeedSettingsController::class, 'destroy'])->name('calendar-feed.destroy');

    Route::get('settings/estado', [AppStatusController::class, 'show'])->name('app-status.show');
    Route::delete('settings/estado/fallos', [AppStatusController::class, 'flushFailed'])->name('app-status.flush-failed');

    Route::patch('settings/appearance', [AppearanceController::class, 'update'])
        ->name('appearance.update');

    Route::middleware('throttle:30,1')->group(function () {
        Route::post('settings/push', [AccountPushController::class, 'store'])->name('account-push.store');
        Route::post('settings/push/status', [AccountPushController::class, 'status'])->name('account-push.status');
        Route::post('settings/push/test', [AccountPushController::class, 'test'])->middleware('throttle:6,1')->name('account-push.test');
        Route::delete('settings/push', [AccountPushController::class, 'destroy'])->name('account-push.destroy');
    });
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
