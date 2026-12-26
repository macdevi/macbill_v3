<?php

namespace App\Http\Controllers;

use App\Services\MidtransPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MidtransWebhookController extends Controller
{
    public function __invoke(Request $request, MidtransPayments $payments): JsonResponse
    {
        $result = $payments->handleCallback($request->getContent(), null);

        return response()->json($result['body'], $result['status']);
    }
}
