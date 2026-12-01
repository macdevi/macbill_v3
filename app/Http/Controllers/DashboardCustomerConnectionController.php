<?php

namespace App\Http\Controllers;

use App\Models\NetworkRouter;
use App\Services\CustomerConnectionMonitor;
use App\Services\DashboardConnectionSummary;
use App\Services\ImportWilayah;

class DashboardCustomerConnectionController extends Controller
{
    public function __invoke(
        NetworkRouter $router,
        DashboardConnectionSummary $summary,
        CustomerConnectionMonitor $monitor
    ) {
        abort_unless(ImportWilayah::routers()->whereKey($router->id)->exists(), 404);

        return response()->json(
            $summary->forRouter($router, $monitor)
        )->header('Cache-Control', 'private, no-store');
    }
}
