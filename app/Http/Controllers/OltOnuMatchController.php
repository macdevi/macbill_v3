<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\NetworkRouter;
use App\Models\Olt;
use App\Models\OltOnu;
use App\Models\Scopes\WilayahScope;
use App\Services\OnuPppoeMatcher;
use App\Services\PppoeActiveReader;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class OltOnuMatchController extends Controller
{
    public function index(Request $request, Olt $olt, PppoeActiveReader $reader, OnuPppoeMatcher $matcher): View
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        abort_unless(in_array($olt->vendor, Olt::ONU_VENDORS, true), 404);

        $onus = OltOnu::query()
            ->where('olt_id', $olt->id)
            ->where('status_code', OltOnu::STATUS_ONLINE)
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

        $allRows = $result['rows'];
        $hiddenCount = 0;

        if (WilayahScope::allowedIds() !== null) {
            $visible = array_values(array_filter(
                $allRows,
                fn (array $row): bool => isset($row['session']['name']) && $customers->has($row['session']['name']),
            ));

            $hiddenCount = count($allRows) - count($visible);
            $allRows = $visible;
        }

        $summary = $matcher->summarize($allRows);

        $status = $request->query('status');
        $status = is_string($status) && in_array($status, OnuPppoeMatcher::STATUSES, true) ? $status : null;

        $rows = $status === null
            ? $allRows
            : array_values(array_filter($allRows, fn (array $row): bool => $row['status'] === $status));

        return view('olts.pppoe-match', [
            'olt' => $olt,
            'onuById' => $onus->keyBy('id'),
            'rows' => $rows,
            'stats' => $summary['stats'],
            'deltas' => $summary['deltas'],
            'customers' => $customers,
            'status' => $status,
            'routerCount' => $routers->count(),
            'failedRouters' => $failedRouters,
            'sessionCount' => count($sessions),
            'hiddenCount' => $hiddenCount,
            'expectedDelta' => OnuPppoeMatcher::EXPECTED_DELTA,
        ]);
    }
}
