<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerNetworkAction;
use App\Models\CustomerRequest;
use App\Models\InternetPackage;
use App\Models\NetworkRouter;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Menerapkan perubahan paket yang sudah disetujui: mengganti profil PPPoE di
 * MikroTik (bila profil normal berbeda), lalu paket di billing. Mengikuti pola
 * CustomerIsolation: penanda tindakan dicatat sebelum menulis ke router.
 */
class CustomerPackageSwitch
{
    public const KIND = 'package_change';

    public function __construct(
        private CustomerPppActionGateway $gateway,
        private IsolationRouterReader $reader
    ) {}

    /**
     * @return string|null done, cancelled, failed, uncertain; null bila tidak ada yang diproses
     */
    public function apply(int $requestId): ?string
    {
        try {
            $reserved = $this->reserve($requestId);
        } catch (UniqueConstraintViolationException $e) {
            Log::warning('Perubahan paket ditunda: akun PPPoE dipakai tindakan lain', ['request_id' => $requestId]);

            return 'failed';
        }

        if ($reserved === null || is_string($reserved)) {
            return $reserved;
        }

        return $this->switchRouter((int) $reserved['action_id'], $reserved['context']);
    }

    /**
     * Menyelesaikan tindakan berstatus uncertain dengan membaca profil akun di router.
     *
     * @return array{applied: int, released: int, unknown: int}
     */
    public function reconcile(): array
    {
        $counts = ['applied' => 0, 'released' => 0, 'unknown' => 0];

        $actions = CustomerNetworkAction::query()
            ->where('kind', self::KIND)
            ->whereNotNull('open_customer_id')
            ->where(function ($query) {
                $query->where('status', 'uncertain')
                    ->orWhere(function ($stale) {
                        $stale->where('status', 'sending')
                            ->where('updated_at', '<', now()->subMinutes(10));
                    });
            })
            ->get();

        foreach ($actions as $action) {
            $counts[$this->reconcileOne($action)]++;
        }

        return [
            'applied' => $counts['applied'],
            'released' => $counts['released'],
            'unknown' => $counts['unknown'],
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    public function finalize(int $actionId, array $result): bool
    {
        try {
            return DB::transaction(function () use ($actionId, $result): bool {
                $action = CustomerNetworkAction::whereKey($actionId)->lockForUpdate()->first();

                if (
                    $action === null
                    || $action->kind !== self::KIND
                    || ! in_array($action->status, ['reserved', 'sending', 'uncertain'], true)
                ) {
                    return false;
                }

                $context = (array) $action->context;
                $item = CustomerRequest::whereKey((int) ($context['request_id'] ?? 0))->lockForUpdate()->first();
                $customer = Customer::withoutGlobalScopes()
                    ->whereKey($action->customer_id)->lockForUpdate()->first();
                $package = InternetPackage::find((int) ($context['to_package_id'] ?? 0));

                if (
                    $item === null
                    || $customer === null
                    || $package === null
                    || (int) $customer->internet_package_id !== (int) ($context['from_package_id'] ?? 0)
                ) {
                    return false;
                }

                $action->update([
                    'status' => 'succeeded',
                    'open_customer_id' => null,
                    'open_target_key' => null,
                    'router_result' => $result,
                    'finished_at' => now(),
                ]);

                $customer->internet_package_id = $package->id;
                $customer->save();

                $item->update(['status' => 'done', 'handled_at' => now()]);

                return true;
            }, 3);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * @return array<string, mixed>|string|null
     */
    private function reserve(int $requestId): array|string|null
    {
        return DB::transaction(function () use ($requestId): array|string|null {
            $item = CustomerRequest::whereKey($requestId)->lockForUpdate()->first();

            if ($item === null || $item->type !== 'package_change' || $item->status !== 'approved') {
                return null;
            }

            $customer = Customer::withoutGlobalScopes()
                ->whereKey($item->customer_id)->lockForUpdate()->first();
            $package = InternetPackage::find($item->requested_package_id);

            if (
                $customer === null
                || $package === null
                || (int) $customer->internet_package_id !== (int) $item->current_package_id
            ) {
                $item->update(['status' => 'cancelled', 'handled_at' => now()]);

                return 'cancelled';
            }

            $plan = CustomerPackageChange::networkPlan($customer, $package);
            $error = CustomerPackageChange::validate($customer, $package) ?? $plan['error'];

            if ($error === null && $customer->service_status !== 'active') {
                $error = 'Pelanggan tidak aktif.';
            }

            if ($error === null && $customer->billingPause()->exists()) {
                $error = 'Pelanggan sedang diisolir.';
            }

            if ($error === null && CustomerNetworkAction::where('open_customer_id', $customer->id)->exists()) {
                $error = 'Masih ada tindakan jaringan yang belum selesai.';
            }

            if ($error !== null) {
                Log::warning('Perubahan paket belum dapat diterapkan', [
                    'request_id' => $item->id,
                    'reason' => $error,
                ]);

                return 'failed';
            }

            if (! $plan['switch']) {
                return $this->commitBilling($item, $customer, $package) ? 'done' : 'failed';
            }

            $router = NetworkRouter::find($customer->network_router_id);

            if ($router === null) {
                return 'failed';
            }

            $context = [
                'router_id' => (int) $router->id,
                'username' => (string) $customer->pppoe_username,
                'from_profile' => (string) $plan['from'],
                'to_profile' => (string) $plan['to'],
                'from_package_id' => (int) $customer->internet_package_id,
                'to_package_id' => (int) $package->id,
                'request_id' => (int) $item->id,
            ];

            $action = CustomerNetworkAction::create([
                'request_key' => (string) Str::uuid(),
                'customer_id' => $customer->id,
                'open_customer_id' => $customer->id,
                'open_target_key' => hash('sha256', $context['router_id'].':'.$context['username']),
                'kind' => self::KIND,
                'status' => 'reserved',
                'actor_id' => null,
                'actor_name' => 'Sistem (jadwal paket)',
                'reason' => 'Perubahan paket terjadwal (permintaan #'.$item->id.')',
                'context' => $context,
            ]);

            return ['action_id' => (int) $action->id, 'context' => $context];
        }, 3);
    }

    private function commitBilling(CustomerRequest $item, Customer $customer, InternetPackage $package): bool
    {
        try {
            $customer->internet_package_id = $package->id;
            $customer->save();
        } catch (ValidationException $e) {
            Log::warning('Perubahan paket ditunda', ['request_id' => $item->id, 'errors' => $e->errors()]);

            return false;
        }

        $item->update(['status' => 'done', 'handled_at' => now()]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function switchRouter(int $actionId, array $context): string
    {
        $armed = false;

        try {
            $router = NetworkRouter::findOrFail((int) $context['router_id']);
            $username = (string) $context['username'];
            $from = (string) $context['from_profile'];
            $to = (string) $context['to_profile'];

            $current = $this->reader->profileOf($router, $username);

            if ($current === $to) {
                $result = [
                    'profile' => $current,
                    'already' => true,
                    'verified_at' => CarbonImmutable::now(InvoicePeriod::TZ)->toIso8601String(),
                ];
            } elseif ($current !== $from) {
                throw new \RuntimeException('Profil akun di router tidak dikenali.');
            } else {
                $result = $this->gateway->change(
                    $router,
                    $username,
                    $from,
                    $to,
                    function (array $before) use ($actionId, &$armed): void {
                        DB::transaction(function () use ($actionId, $before) {
                            $locked = CustomerNetworkAction::whereKey($actionId)->lockForUpdate()->firstOrFail();

                            if ($locked->status !== 'reserved') {
                                throw new \RuntimeException('Operation changed');
                            }

                            $locked->update(['status' => 'sending', 'router_before' => $before]);
                        }, 3);

                        $armed = true;
                    }
                );

                if (! $armed || ($result['profile'] ?? null) !== $to) {
                    throw new \RuntimeException('Hasil router tidak valid.');
                }
            }
        } catch (Throwable $e) {
            report($e);

            if ($armed) {
                $this->markUncertain($actionId);

                return 'uncertain';
            }

            $this->release($actionId);

            return 'failed';
        }

        if ($this->finalize($actionId, $result)) {
            return 'done';
        }

        if (CustomerNetworkAction::whereKey($actionId)->value('status') === 'reserved') {
            $this->release($actionId);

            return 'failed';
        }

        $this->markUncertain($actionId);

        return 'uncertain';
    }

    private function markUncertain(int $actionId): void
    {
        CustomerNetworkAction::whereKey($actionId)
            ->where('status', 'sending')
            ->update(['status' => 'uncertain']);
    }

    private function release(int $actionId): void
    {
        CustomerNetworkAction::whereKey($actionId)
            ->whereIn('status', ['reserved', 'sending'])
            ->update([
                'status' => 'rejected',
                'open_customer_id' => null,
                'open_target_key' => null,
                'finished_at' => now(),
            ]);
    }

    private function reconcileOne(CustomerNetworkAction $action): string
    {
        $context = (array) $action->context;
        $router = NetworkRouter::find((int) ($context['router_id'] ?? 0));
        $username = (string) ($context['username'] ?? '');

        if ($router === null || $username === '') {
            return 'unknown';
        }

        try {
            $profile = $this->reader->profileOf($router, $username);
        } catch (Throwable $e) {
            report($e);

            return 'unknown';
        }

        if ($profile === ($context['to_profile'] ?? null)) {
            $applied = $this->finalize((int) $action->id, [
                'profile' => $profile,
                'reconciled' => true,
                'verified_at' => CarbonImmutable::now(InvoicePeriod::TZ)->toIso8601String(),
            ]);

            return $applied ? 'applied' : 'unknown';
        }

        if ($profile === ($context['from_profile'] ?? null)) {
            $action->update([
                'status' => 'rejected',
                'open_customer_id' => null,
                'open_target_key' => null,
                'router_result' => ['profile' => $profile, 'reconciled' => true],
                'finished_at' => now(),
            ]);

            return 'released';
        }

        return 'unknown';
    }
}
