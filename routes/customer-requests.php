<?php

use App\Http\Controllers\CustomerRequestController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:access-billing'])
    ->prefix('requests')
    ->name('requests.')
    ->group(function () {
        Route::get('/', [CustomerRequestController::class, 'index'])->name('index');
        Route::post('/{id}/approve', [CustomerRequestController::class, 'approve'])
            ->whereNumber('id')->middleware('throttle:30,1,requests-approve')->name('approve');
        Route::post('/{id}/reject', [CustomerRequestController::class, 'reject'])
            ->whereNumber('id')->middleware('throttle:30,1,requests-reject')->name('reject');
        Route::post('/{id}/complete', [CustomerRequestController::class, 'complete'])
            ->whereNumber('id')->middleware('throttle:30,1,requests-complete')->name('complete');
        Route::post('/{id}/preview', [CustomerRequestController::class, 'preview'])
            ->whereNumber('id')->middleware('throttle:10,1,requests-preview')->name('preview');
        Route::post('/{id}/unschedule', [CustomerRequestController::class, 'unschedule'])
            ->whereNumber('id')->middleware('throttle:30,1,requests-unschedule')->name('unschedule');
    });
