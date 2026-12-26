<?php

namespace App\Services;

use App\Models\BillingSetting;
use App\Models\Customer;
use App\Models\NetworkRouter;
use App\Models\Scopes\WilayahScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CustomerUsageMeter
{
    public function __construct(
        private PppoeTrafficReader $reader = new PppoeTrafficReader
    ) {}

    /**
     * @return array{routers_ok: int, routers_failed: int, customers: int}
     */
    public function collect(bool $countCurrentSession = false): array
    {
        $settings = BillingSetting::current();
        $now = CarbonImmutable::now(InvoicePeriod::TZ);
        $stats = ['routers_ok' => 0, 'routers_failed' => 0, 'customers' => 0];

        $groups = Customer::withoutGlobalScope(WilayahScope::class)
            ->with('router')
            ->where('service_type', 'pppoe')
            ->whereNotNull('pppoe_username')
            ->whereNotNull('network_router_id')
            ->whereNotIn('service_status', ['stopped', 'pending'])
            ->get()
            ->groupBy('network_router_id');

        foreach ($groups as $group) {
            $router = $group->first()?->router;

            if (! $router instanceof NetworkRouter) {
                continue;
            }

            try {
                $counters = $this->reader->read($router);
            } catch (\Throwable $ignored) {
                $stats['routers_failed']++;

                continue;
            }

            $stats['routers_ok']++;

            foreach ($group as $customer) {
                $this->apply(
                    $customer,
                    $counters[(string) $customer->pppoe_username] ?? null,
                    $now,
                    $this->periodFor($customer, $settings),
                    $countCurrentSession
                );
                $stats['customers']++;
            }
        }

        return $stats;
    }

    /**
     * @return array{issued_on: CarbonImmutable, period_start: CarbonImmutable, period_end: CarbonImmutable}
     */
    public function periodFor(Customer $customer, BillingSetting $settings): array
    {
        $day = (int) ($customer->invoice_day ?? $settings->default_invoice_day ?? 1);
        $today = InvoicePeriod::today();
        $anchor = InvoicePeriod::anchor($today->year, $today->month, $day);
        $issue = $today->lt($anchor)
            ? $today
            : $today->startOfMonth()->addMonthNoOverflow();

        /** @var array{issued_on: CarbonImmutable, period_start: CarbonImmutable, period_end: CarbonImmutable} $period */
        $period = InvoicePeriod::forIssueMonth($issue->year, $issue->month, $day);

        return $period;
    }

    /**
     * @param  array{rx: int, tx: int}|null  $counter
     * @param  array{issued_on: CarbonImmutable, period_start: CarbonImmutable, period_end: CarbonImmutable}  $period
     */
    public function apply(
        Customer $customer,
        ?array $counter,
        CarbonImmutable $now,
        array $period,
        bool $countCurrentSession = false
    ): void {
        DB::transaction(function () use ($customer, $counter, $now, $period, $countCurrentSession) {
            DB::table('customer_usage_cursors')->insertOrIgnore([
                'customer_id' => $customer->id,
                'last_rx' => 0,
                'last_tx' => 0,
                'session_up' => false,
                'polled_at' => null,
            ]);

            $cursor = DB::table('customer_usage_cursors')
                ->where('customer_id', $customer->id)
                ->lockForUpdate()
                ->first();

            if ($cursor === null) {
                return;
            }

            $stamp = $now->format('Y-m-d H:i:s');

            if ($counter === null) {
                DB::table('customer_usage_cursors')
                    ->where('customer_id', $customer->id)
                    ->update(['last_rx' => 0, 'last_tx' => 0, 'session_up' => false, 'polled_at' => $stamp]);

                return;
            }

            $baselineOnly = $cursor->polled_at === null && ! $countCurrentSession;
            $fresh = ! $cursor->session_up
                || $counter['rx'] < (int) $cursor->last_rx
                || $counter['tx'] < (int) $cursor->last_tx;

            $deltaRx = $baselineOnly ? 0 : ($fresh ? $counter['rx'] : $counter['rx'] - (int) $cursor->last_rx);
            $deltaTx = $baselineOnly ? 0 : ($fresh ? $counter['tx'] : $counter['tx'] - (int) $cursor->last_tx);

            $start = $period['period_start']->format('Y-m-d');

            DB::table('customer_usage_periods')->insertOrIgnore([
                'customer_id' => $customer->id,
                'period_start' => $start,
                'period_end' => $period['period_end']->format('Y-m-d'),
                'rx_bytes' => 0,
                'tx_bytes' => 0,
            ]);

            DB::table('customer_usage_periods')
                ->where('customer_id', $customer->id)
                ->where('period_start', $start)
                ->incrementEach(['rx_bytes' => $deltaRx, 'tx_bytes' => $deltaTx]);

            DB::table('customer_usage_cursors')
                ->where('customer_id', $customer->id)
                ->update([
                    'last_rx' => $counter['rx'],
                    'last_tx' => $counter['tx'],
                    'session_up' => true,
                    'polled_at' => $stamp,
                ]);
        });
    }

    /**
     * @return array{enabled: bool, total: string}
     */
    public function summary(Customer $customer): array
    {
        $period = $this->periodFor($customer, BillingSetting::current());

        $row = DB::table('customer_usage_periods')
            ->where('customer_id', $customer->id)
            ->where('period_start', $period['period_start']->format('Y-m-d'))
            ->first();

        return [
            'enabled' => $customer->service_type === 'pppoe',
            'total' => self::format((int) ($row->tx_bytes ?? 0) + (int) ($row->rx_bytes ?? 0)),
        ];
    }

    public static function format(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2, ',', '.').' GB';
        }

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1, ',', '.').' MB';
        }

        return number_format($bytes / 1024, 0, ',', '.').' KB';
    }
}
