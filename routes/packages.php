<?php

use App\Http\Controllers\InternetPackageController;
use App\Http\Controllers\PackageProfileDetailsController;
use App\Http\Controllers\PackageSyncController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:manage-system'])
    ->prefix('packages')
    ->name('packages.')
    ->group(function () {
        Route::post('/{package}/routers/{router}/preview', [PackageSyncController::class, 'preview'])
            ->middleware('throttle:12,1,packages-1')->name('preview');
        Route::post('/{package}/routers/{router}/push', [PackageSyncController::class, 'push'])
            ->middleware('throttle:6,1,packages-2')->name('push');
        Route::get('/router-profiles/{router}/details', PackageProfileDetailsController::class)
            ->middleware('throttle:60,1,packages-3')->name('profile-details');
        Route::get('/', [InternetPackageController::class, 'index'])->name('index');
        Route::post('/', [InternetPackageController::class, 'store'])->name('store');
        Route::put('/offered', [InternetPackageController::class, 'offered'])->name('offered');
        Route::put('/{package}', [InternetPackageController::class, 'update'])->name('update');
        Route::delete('/{package}', [InternetPackageController::class, 'destroy'])->name('destroy');
    });
