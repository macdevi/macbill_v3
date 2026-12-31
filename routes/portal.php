<?php

use App\Http\Controllers\PortalBillingController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PortalPackageController;
use App\Http\Controllers\PortalPaymentController;
use App\Http\Controllers\PortalRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('portal')->name('portal.')->group(function () {
    Route::post('/logout', [PortalController::class, 'logout'])->name('logout');

    Route::middleware('portal')->group(function () {
        Route::get('/', [PortalController::class, 'home'])->name('home');
        Route::get('/bantuan', [PortalController::class, 'help'])->name('help');
        Route::post('/bantuan', [PortalRequestController::class, 'store'])
            ->middleware('throttle:5,1,portal-request')->name('requests.store');
        Route::get('/paket', [PortalPackageController::class, 'index'])->name('packages');
        Route::post('/paket', [PortalPackageController::class, 'store'])
            ->middleware('throttle:6,1,portal-package')->name('packages.store');
        Route::post('/paket/{id}/batal', [PortalPackageController::class, 'cancel'])
            ->whereNumber('id')->middleware('throttle:10,1,portal-package-cancel')->name('packages.cancel');
        Route::get('/tagihan', [PortalBillingController::class, 'invoices'])->name('invoices');
        Route::get('/riwayat', [PortalBillingController::class, 'history'])->name('history');
        Route::get('/nota/{id}', [PortalBillingController::class, 'receipt'])
            ->whereNumber('id')->name('receipts.show');

        Route::get('/bayar', [PortalPaymentController::class, 'create'])->name('pay');
        Route::post('/bayar', [PortalPaymentController::class, 'store'])
            ->middleware('throttle:6,1,portal-pay')->name('pay.store');
        Route::post('/bayar/konfirmasi', [PortalPaymentController::class, 'confirm'])
            ->middleware('throttle:6,1,portal-pay-confirm')->name('pay.confirm');
        Route::get('/bayar/qris', [PortalPaymentController::class, 'qrisImage'])
            ->middleware('throttle:60,1,portal-pay-qris')->name('pay.qris');
        Route::get('/bayar/{id}', [PortalPaymentController::class, 'show'])
            ->whereNumber('id')->name('payments.show');
        Route::get('/bayar/{id}/status', [PortalPaymentController::class, 'status'])
            ->whereNumber('id')->middleware('throttle:60,1,portal-pay-status')->name('payments.status');
        Route::get('/bayar/{id}/qr', [PortalPaymentController::class, 'qr'])
            ->whereNumber('id')->middleware('throttle:20,1,portal-pay-qr')->name('payments.qr');
        Route::post('/bayar/{id}/batal', [PortalPaymentController::class, 'cancel'])
            ->whereNumber('id')->middleware('throttle:10,1,portal-pay-cancel')->name('payments.cancel');
    });
});
