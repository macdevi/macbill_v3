<?php

use App\Http\Controllers\MidtransWebhookController;
use App\Http\Controllers\TripayWebhookController;
use Illuminate\Support\Facades\Route;

// Dimuat tanpa grup 'web' (tanpa sesi, CSRF, dan IdleLock). Keamanan ada di signature.
Route::post('/webhooks/tripay', TripayWebhookController::class)
    ->middleware('throttle:120,1,tripay-webhook')
    ->name('webhooks.tripay');

Route::post('/webhooks/midtrans', MidtransWebhookController::class)
    ->middleware('throttle:120,1,midtrans-webhook')
    ->name('webhooks.midtrans');
