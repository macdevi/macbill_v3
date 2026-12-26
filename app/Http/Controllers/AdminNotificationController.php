<?php

namespace App\Http\Controllers;

use App\Models\CustomerRequest;
use Carbon\CarbonImmutable;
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
                'url' => route('requests.index'),
                'title' => $this->title($request),
                'detail' => $this->detail($request),
                'time' => $this->relativeTime($request),
            ])
            ->values();

        return response()->json(['count' => $count, 'items' => $items]);
    }

    private function relativeTime(CustomerRequest $request): string
    {
        $time = CarbonImmutable::parse($request->created_at)->locale('id');

        return $time instanceof CarbonImmutable ? $time->diffForHumans() : '';
    }

    private function title(CustomerRequest $request): string
    {
        $name = (string) (data_get($request->customer, 'name') ?? 'Pelanggan');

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
            return (string) (data_get($request->currentPackage, 'name') ?? '-')
                .' → '.(string) (data_get($request->requestedPackage, 'name') ?? '-');
        }

        return Str::limit((string) $request->message, 80);
    }
}
