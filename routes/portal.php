<?php

use App\Http\Controllers\PortalBillingController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PortalPaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('portal')->name('portal.')->group(function () {
    Route::post('/logout', [PortalController::class, 'logout'])->name('logout');

    Route::middleware('portal')->group(function () {
        Route::get('/', [PortalController::class, 'home'])->name('home');
        Route::get('/bantuan', [PortalController::class, 'help'])->name('help');
        Route::get('/tagihan', [PortalBillingController::class, 'invoices'])->name('invoices');
        Route::get('/riwayat', [PortalBillingController::class, 'history'])->name('history');
        Route::get('/nota/{id}', [PortalBillingController::class, 'receipt'])
            ->whereNumber('id')->name('receipts.show');

        Route::get('/bayar', [PortalPaymentController::class, 'create'])->name('pay');
        Route::post('/bayar', [PortalPaymentController::class, 'store'])
            ->middleware('throttle:6,1,portal-pay')->name('pay.store');
        Route::get('/bayar/{id}', [PortalPaymentController::class, 'show'])
            ->whereNumber('id')->name('payments.show');
    });
});
