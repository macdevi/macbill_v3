<?php

namespace App\Http\Controllers;

use App\Services\ServiceStatusSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServiceStatusController extends Controller
{
    public function __invoke(Request $request, ServiceStatusSummary $summary): JsonResponse
    {
        $user = $request->user();
        abort_unless(
            $user !== null && ($user->can('access-billing') || $user->can('manage-system')),
            403
        );

        return response()->json($summary->build())->header('Cache-Control', 'private, no-store');
    }
}
