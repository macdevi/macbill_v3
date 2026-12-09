<?php

use App\Http\Controllers\OltController;
use App\Http\Controllers\OltOnuController;
use App\Http\Controllers\OltOnuLinkController;
use App\Http\Controllers\OltOnuMatchController;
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
        Route::delete('/{olt}/onus', [OltOnuController::class, 'clear'])
            ->middleware('throttle:6,1,olts-clear')
            ->name('onus.clear');
        Route::get('/{olt}/onus/table', [OltOnuController::class, 'table'])
            ->middleware('throttle:30,1,olts-table')
            ->name('onus.table');
        Route::post('/{olt}/onus/sync', [OltOnuController::class, 'sync'])
            ->middleware('throttle:12,1,olts-onu')
            ->name('onus.sync');
        Route::get('/{olt}/onus/pppoe', [OltOnuMatchController::class, 'index'])
            ->middleware('throttle:6,1,olts-match')
            ->name('onus.pppoe');
        Route::post('/{olt}/onus/pppoe/link', [OltOnuLinkController::class, 'apply'])
            ->middleware('throttle:6,1,olts-link')
            ->name('onus.link');
        Route::delete('/{olt}/onus/{onu}/customer', [OltOnuLinkController::class, 'unlink'])
            ->middleware('throttle:30,1,olts-unlink')
            ->whereNumber('onu')
            ->name('onus.unlink');
    });
