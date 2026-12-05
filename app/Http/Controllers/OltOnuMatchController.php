<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\NetworkRouter;
use App\Models\Olt;
use App\Models\OltOnu;
use App\Services\OnuPppoeMatcher;
use App\Services\PppoeActiveReader;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class OltOnuMatchController extends Controller
{
    public function index(Request $request, Olt $olt, PppoeActiveReader $reader, OnuPppoeMatcher $matcher): View
    {
        abort_unless($olt->vendor === 'hsgq', 404);

        $onus = OltOnu::query()
            ->where('olt_id', $olt->id)
            ->orderBy('pon_port')
            ->orderBy('onu_number')
            ->get();

        $routers = NetworkRouter::query()->orderBy('name')->get();
        $sessions = [];
        $failedRouters = [];

        foreach ($routers as $router) {
            try {
                foreach ($reader->read($router) as $session) {
                    $sessions[] = $session + ['router' => $router->name];
                }
            } catch (Throwable $ignored) {
                $failedRouters[] = $router->name;
            }
        }

        $result = $matcher->match(
            $onus->map(fn (OltOnu $onu): array => [
                'id' => $onu->id,
                'mac' => $onu->mac,
                'name' => $onu->name,
            ])->all(),
            $sessions,
        );

        $names = collect($result['rows'])
            ->map(fn (array $row): ?string => $row['session']['name'] ?? null)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $customers = $names === []
            ? collect()
            : Customer::query()
                ->whereIn('pppoe_username', $names)
                ->get(['id', 'name', 'pppoe_username'])
                ->groupBy('pppoe_username');

        $status = $request->query('status');
        $status = is_string($status) && in_array($status, OnuPppoeMatcher::STATUSES, true) ? $status : null;

        $rows = $status === null
            ? $result['rows']
            : array_values(array_filter($result['rows'], fn (array $row): bool => $row['status'] === $status));

        return view('olts.pppoe-match', [
            'olt' => $olt,
            'onuById' => $onus->keyBy('id'),
            'rows' => $rows,
            'stats' => $result['stats'],
            'deltas' => $result['deltas'],
            'customers' => $customers,
            'status' => $status,
            'routerCount' => $routers->count(),
            'failedRouters' => $failedRouters,
            'sessionCount' => count($sessions),
            'expectedDelta' => OnuPppoeMatcher::EXPECTED_DELTA,
        ]);
    }
}
