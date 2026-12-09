<?php

namespace App\Services;

use App\Models\Olt;
use App\Models\OltOnu;
use App\Models\Scopes\WilayahScope;
use Illuminate\Http\Request;

class OltOnuListing
{
    public const LIMIT = 500;

    public const RX_BAD_BELOW = -27.0;

    /**
     * @return array<string, mixed>
     */
    public function for(Olt $olt, Request $request): array
    {
        $scoped = WilayahScope::allowedIds() !== null;

        $base = OltOnu::query()->where('olt_id', $olt->id);

        if ($scoped) {
            $base->whereHas('customer');
        }

        $summary = [
            'total' => (clone $base)->count(),
            'online' => (clone $base)->where('status_code', OltOnu::STATUS_ONLINE)->count(),
            'offline' => (clone $base)->where('status_code', OltOnu::STATUS_OFFLINE)->count(),
            'rx_bad' => (clone $base)->whereNotNull('rx_power')
                ->where('rx_power', '<', self::RX_BAD_BELOW)->count(),
        ];

        $ponPorts = (clone $base)->select('pon_port')->distinct()
            ->orderBy('pon_port')->pluck('pon_port');

        $query = (clone $base)->with('customer:id,name,pppoe_username')
            ->orderBy('pon_port')->orderBy('onu_number');

        $pon = $request->integer('pon');
        if ($pon > 0) {
            $query->where('pon_port', $pon);
        }

        $status = $request->string('status')->toString();
        if ($status === 'online') {
            $query->where('status_code', OltOnu::STATUS_ONLINE);
        } elseif ($status === 'offline') {
            $query->where('status_code', OltOnu::STATUS_OFFLINE);
        } elseif ($status === 'rx_bad') {
            $query->whereNotNull('rx_power')->where('rx_power', '<', self::RX_BAD_BELOW);
        }

        $search = trim($request->string('q')->toString());
        if ($search !== '') {
            $query->where(function ($where) use ($search, $scoped): void {
                $where->where(function ($label) use ($search, $scoped): void {
                    $label->where(function ($match) use ($search): void {
                        $match->where('name', 'like', '%'.$search.'%')
                            ->orWhere('mac', 'like', '%'.$search.'%');
                    });

                    if ($scoped) {
                        $label->where(function ($visible): void {
                            $visible->whereNull('customer_id')->orWhereHas('customer');
                        });
                    }
                })
                    ->orWhere('model', 'like', '%'.$search.'%')
                    ->orWhere('vendor', 'like', '%'.$search.'%')
                    ->orWhereHas('customer', function ($customer) use ($search): void {
                        $customer->where(function ($match) use ($search): void {
                            $match->where('name', 'like', '%'.$search.'%')
                                ->orWhere('pppoe_username', 'like', '%'.$search.'%');
                        });
                    });
            });
        }

        return [
            'olt' => $olt,
            'onus' => $query->limit(self::LIMIT)->get(),
            'summary' => $summary,
            'ponPorts' => $ponPorts,
            'ponStats' => (clone $base)
                ->selectRaw('pon_port, count(*) as total, sum(case when status_code = ? then 1 else 0 end) as online', [OltOnu::STATUS_ONLINE])
                ->groupBy('pon_port')->get()->keyBy('pon_port'),
            'filters' => ['pon' => $pon, 'status' => $status, 'q' => $search],
            'lastSync' => (clone $base)->max('synced_at'),
            'limit' => self::LIMIT,
            'scoped' => $scoped,
        ];
    }
}
