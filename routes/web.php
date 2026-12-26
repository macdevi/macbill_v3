<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardCustomerConnectionController;
use App\Http\Controllers\DashboardCustomerDetailController;
use App\Http\Controllers\ResourceController;
use App\Http\Controllers\ServiceStatusController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('dashboard/customer-connections/{router}', [
        DashboardCustomerConnectionController::class,
        '__invoke',
    ])->middleware(['can:access-billing', 'throttle:90,1,dash-status'])
        ->whereNumber('router')
        ->name('dashboard.customer-status');

    Route::get('dashboard/customer-details', [
        DashboardCustomerDetailController::class,
        '__invoke',
    ])->middleware(['can:access-billing', 'throttle:90,1,dash-detail'])
        ->name('dashboard.customer-details');
});

require __DIR__.'/lock.php';

require __DIR__.'/settings.php';

require __DIR__.'/routers.php';

require __DIR__.'/olts.php';

require __DIR__.'/packages.php';

require __DIR__.'/billing-settings.php';

require __DIR__.'/customers.php';
require __DIR__.'/pasang-baru.php';

require __DIR__.'/customer-pppoe-import.php';

require __DIR__.'/customer-excel.php';

require __DIR__.'/customer-excel-import.php';

require __DIR__.'/customer-history.php';

require __DIR__.'/customer-network.php';

require __DIR__.'/invoices.php';

require __DIR__.'/expenses.php';

require __DIR__.'/business-profile.php';
require __DIR__.'/users.php';
require __DIR__.'/wilayah.php';
require __DIR__.'/portal.php';
require __DIR__.'/notifications.php';
require __DIR__.'/customer-requests.php';

require __DIR__.'/data-reset.php';

Route::middleware(['auth'])->group(function () {
    Route::get('/resource', [ResourceController::class, 'index'])->name('resource');
    Route::get('/resource/data', [ResourceController::class, 'data']);
});

Route::middleware(['auth', 'verified', 'throttle:60,1,dash-services'])
    ->get('dashboard/service-status', ServiceStatusController::class)
    ->name('dashboard.service-status');
