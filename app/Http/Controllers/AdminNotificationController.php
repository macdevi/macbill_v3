<?php

namespace App\Http\Controllers;

use App\Models\CustomerRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class AdminNotificationController extends Controller
{
    public function summary(): JsonResponse
    {
        $query = CustomerRequest::query()
            ->where('status', 'pending')
            ->whereHas('customer');

        $count = (clone $query)->count();

        $items = $query
            ->with(['customer', 'currentPackage', 'requestedPackage'])
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (CustomerRequest $request) => [
                'id' => $request->id,
                'title' => $this->title($request),
                'detail' => $this->detail($request),
                'time' => $request->created_at?->locale('id')->diffForHumans() ?? '',
            ])
            ->values();

        return response()->json(['count' => $count, 'items' => $items]);
    }

    private function title(CustomerRequest $request): string
    {
        $name = $request->customer?->name ?? 'Pelanggan';

        return match ($request->type) {
            'package_change' => 'Perubahan paket: '.$name,
            'complaint' => 'Keluhan: '.$name,
            'billing' => 'Tagihan: '.$name,
            default => 'Permintaan: '.$name,
        };
    }

    private function detail(CustomerRequest $request): string
    {
        if ($request->type === 'package_change') {
            return ($request->currentPackage?->name ?? '-')
                .' → '.($request->requestedPackage?->name ?? '-');
        }

        return Str::limit((string) $request->message, 80);
    }
}
