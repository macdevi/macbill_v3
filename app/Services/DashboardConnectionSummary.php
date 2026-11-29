<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\NetworkRouter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardConnectionSummary
{
    public function context(): array
    {
        $groups = Customer::query()
            ->select('service_type', 'network_router_id')
            ->selectRaw('COUNT(*) as aggregate_count')
            ->groupBy('service_type', 'network_router_id')
            ->get();

        $total = 0;
        $unsupported = 0;
        $unassigned = 0;
        $routers = [];

        foreach ($groups as $group) {
            $count = (int) $group->aggregate_count;
            $total += $count;

            if ($group->service_type !== 'pppoe') {
                $unsupported += $count;

                continue;
            }

            if (! $group->network_router_id) {
                $unassigned += $count;

                continue;
            }

        }

        // Pelanggan terisolir dihitung di kategori Isolir saja.
        $routers = $this->withoutIsolated(Customer::query())
            ->where('service_type', 'pppoe')
            ->whereNotNull('network_router_id')
            ->select('network_router_id')
            ->selectRaw('COUNT(*) as aggregate_count')
            ->groupBy('network_router_id')
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->network_router_id,
                'total' => (int) $row->getAttribute('aggregate_count'),
            ])
            ->sortBy('id')
            ->values()
            ->all();

        return compact('total', 'unsupported', 'unassigned', 'routers');
    }

    public function forRouter(
        NetworkRouter $router,
        CustomerConnectionMonitor $monitor
    ): array {
        $customers = $this->withoutIsolated(
            Customer::where('network_router_id', $router->id)
                ->where('service_type', 'pppoe')
        )->get(['id', 'name', 'pppoe_username']);

        $snapshot = [
            'available' => false,
            'sessions' => [],
            'checked_at' => null,
        ];

        if ($customers->isNotEmpty()) {
            try {
                $snapshot = $monitor->snapshot($router);
            } catch (\Throwable $ignored) {
                // Kegagalan pemeriksaan tetap Unknown, bukan Offline.
            }
        }

        $counts = ['online' => 0, 'offline' => 0, 'unknown' => 0];
        $detailRows = [];

        foreach ($customers as $customer) {
            $state = CustomerConnectionMonitor::state(
                $snapshot['available'],
                $snapshot['sessions'],
                $customer->pppoe_username
            );

            $counts[$state]++;
            if ($state !== 'unknown') {
                $detailRows[] = [
                    'id' => (int) $customer->id,
                    'code' => $customer->code,
                    'name' => (string) $customer->name,
                    'service_type' => 'pppoe',
                    'pppoe_username' => (string) $customer->pppoe_username,
                    'state' => $state,
                ];
            }
        }

        return [
            'router_id' => (int) $router->id,
            'total' => $customers->count(),
            'customers' => $detailRows,
            ...$counts,
            'available' => (bool) $snapshot['available'],
            'checked_at' => $snapshot['checked_at'],
        ];
    }

    // Definisi sama dengan popup Isolir: ada jeda billing dan tidak sedang diproses.
    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    private function withoutIsolated(Builder $query): Builder
    {
        if (
            ! Schema::hasTable('customer_network_actions')
            || ! Schema::hasTable('customer_billing_pauses')
        ) {
            return $query;
        }

        $pending = DB::table('customer_network_actions')
            ->whereNotNull('open_customer_id')->select('open_customer_id');

        $isolated = DB::table('customer_billing_pauses')
            ->whereNotNull('open_customer_id')
            ->whereNotIn('open_customer_id', $pending)
            ->select('open_customer_id');

        return $query->whereNotIn('id', $isolated);
    }
}
