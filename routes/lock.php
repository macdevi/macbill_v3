<?php

use App\Http\Controllers\LockController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('terkunci', [LockController::class, 'show'])->name('lock.show');
    Route::post('terkunci/buka', [LockController::class, 'unlock'])
        ->middleware('throttle:5,1')
        ->name('lock.unlock');
    Route::post('terkunci/ping', [LockController::class, 'ping'])->name('lock.ping');
    Route::post('terkunci/kunci', [LockController::class, 'lockNow'])->name('lock.now');
});
