<?php

use App\Http\Controllers\BillingSettingController;
use App\Http\Controllers\LoginScreenExtraController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:manage-users'])
    ->prefix('billing-settings')
    ->name('billing-settings.')
    ->group(function () {
        Route::get('/', [BillingSettingController::class, 'index'])->name('index');
        Route::put('/', [BillingSettingController::class, 'update'])
            ->middleware('throttle:20,1,billing-settings-1')
            ->name('update');
        Route::put('/login-screen', [BillingSettingController::class, 'updateLoginScreen'])
            ->middleware('throttle:20,1,billing-settings-2')
            ->name('login-screen');
        Route::get('/login-extra', [LoginScreenExtraController::class, 'edit'])
            ->name('login-extra');
        Route::put('/login-extra', [LoginScreenExtraController::class, 'update'])
            ->middleware('throttle:20,1,billing-settings-6')
            ->name('login-extra.update');
        Route::put('/login-logo', [LoginScreenExtraController::class, 'logo'])
            ->middleware('throttle:10,1,billing-settings-7')
            ->name('login-logo');
        Route::put('/favicon', [BillingSettingController::class, 'updateFavicon'])
            ->middleware('throttle:10,1,billing-settings-3')
            ->name('favicon');
        Route::put('/payments', [BillingSettingController::class, 'updatePayments'])
            ->middleware('throttle:10,1,billing-settings-4')
            ->name('payments');
        Route::post('/payment-fees', [BillingSettingController::class, 'updatePaymentFees'])->name('payment-fees');
        Route::post('/payments/test', [BillingSettingController::class, 'testPayments'])
            ->middleware('throttle:6,1,billing-settings-5')
            ->name('payments.test');
    });
