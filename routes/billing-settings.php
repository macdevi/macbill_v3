<?php

use App\Http\Controllers\BillingSettingController;
use App\Http\Controllers\LoginScreenExtraController;
use App\Http\Controllers\ManualPaymentSettingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:manage-users'])
    ->prefix('billing-settings')
    ->name('billing-settings.')
    ->group(function () {
        Route::get('/', [ManualPaymentSettingController::class, 'page'])->name('index');
        Route::put('/', [BillingSettingController::class, 'update'])
            ->middleware('throttle:20,1,billing-settings-1')
            ->name('update');
        Route::put('/login-screen', [LoginScreenExtraController::class, 'update'])
            ->middleware('throttle:20,1,billing-settings-2')
            ->name('login-screen');
        Route::put('/favicon', [BillingSettingController::class, 'updateFavicon'])
            ->middleware('throttle:10,1,billing-settings-3')
            ->name('favicon');
        Route::put('/payments', [BillingSettingController::class, 'updatePayments'])
            ->middleware('throttle:10,1,billing-settings-4')
            ->name('payments');
        Route::put('/manual-payment', [ManualPaymentSettingController::class, 'update'])
            ->middleware('throttle:10,1,billing-settings-6')
            ->name('manual-payment');
        Route::get('/manual-payment/qris', [ManualPaymentSettingController::class, 'qris'])
            ->name('manual-qris');
        Route::post('/payment-fees', [BillingSettingController::class, 'updatePaymentFees'])->name('payment-fees');
        Route::post('/payments/test', [BillingSettingController::class, 'testPayments'])
            ->middleware('throttle:6,1,billing-settings-5')
            ->name('payments.test');
    });
