<?php

namespace App\Http\Controllers;

use App\Services\TripayPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TripayWebhookController extends Controller
{
    public function __invoke(Request $request, TripayPayments $payments): JsonResponse
    {
        $result = $payments->handleCallback(
            $request->getContent(),
            $request->header('X-Callback-Signature')
        );

        return response()->json($result['body'], $result['status']);
    }
}
