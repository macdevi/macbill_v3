<?php

use App\Http\Controllers\OltController;
use App\Http\Controllers\OltOnuController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:manage-system'])
    ->prefix('olts')
    ->name('olts.')
    ->group(function () {
        Route::get('/', [OltController::class, 'index'])->name('index');
        Route::post('/', [OltController::class, 'store'])->name('store');
        Route::put('/{olt}', [OltController::class, 'update'])->name('update');
        Route::delete('/{olt}', [OltController::class, 'destroy'])->name('destroy');
        Route::post('/{olt}/status', [OltController::class, 'status'])
            ->middleware('throttle:6,1,olts-1')
            ->name('status');
        Route::get('/{olt}/onus', [OltOnuController::class, 'index'])->name('onus');
        Route::post('/{olt}/onus/sync', [OltOnuController::class, 'sync'])
            ->middleware('throttle:6,1,olts-onu')
            ->name('onus.sync');
    });
