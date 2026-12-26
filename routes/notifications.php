<?php

use App\Http\Controllers\AdminNotificationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:access-billing', 'throttle:60,1,notif-summary'])
    ->get('notifications/summary', [AdminNotificationController::class, 'summary'])
    ->name('notifications.summary');
