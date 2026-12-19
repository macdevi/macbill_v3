<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerBillingPause;
use App\Models\CustomerNetworkAction;
use App\Models\NetworkRouter;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Menyelesaikan aksi isolir/buka isolir berstatus 'uncertain' dengan membaca
 * profil akun di MikroTik (read-only), lalu menyamakan catatan billing.
 */
class CustomerIsolationReconciler
{
    public function __construct(private IsolationRouterReader $reader) {}

    public static function decide(
        string $kind,
        string $profile,
        string $normal,
        string $isolation
    ): string {
        if ($normal === '' || $isolation === '' || $normal === $isolation) {
            return 'unknown';
        }

        $target = $kind === 'isolate' ? $isolation : $normal;
        $origin = $kind === 'isolate' ? $normal : $isolation;

        if ($profile === $target) {
            return 'applied';
        }

        if ($profile === $origin) {
            return 'not_applied';
        }

        return 'unknown';
    }

    /**
     * @return array{result: string, message: string}
     */
    private function out(string $result, string $message): array
    {
        return ['result' => $result, 'message' => $message];
    }

    /**
     * @return array{result: string, message: string}
     */
    public function reconcile(int $actionId, ?User $actor = null): array
    {
        $action = CustomerNetworkAction::find($actionId);

        if (
            ! $action
            || $action->status !== 'uncertain'
            || $action->open_customer_id === null
            || ! in_array($action->kind, ['isolate', 'restore'], true)
        ) {
            return $this->out('skipped', 'Tindakan ini tidak perlu diperiksa.');
        }

        $raw = $action->getAttribute('context');
        /** @var array<string, mixed> $ctx */
        $ctx = is_array($raw) ? $raw : [];

        $username = (string) ($ctx['username'] ?? '');
        $normal = (string) ($ctx['normal_profile'] ?? '');
        $isolation = (string) ($ctx['isolation_profile'] ?? '');
        $router = NetworkRouter::find((int) ($ctx['router_id'] ?? 0));
        $customer = Customer::withoutGlobalScopes()->find($action->customer_id);

        if (
            ! $router instanceof NetworkRouter
            || ! $customer instanceof Customer
            || $username === ''
            || $customer->pppoe_username !== $username
            || (int) $customer->network_router_id !== (int) $router->id
        ) {
            return $this->out('unknown', 'Data pelanggan atau router berubah sejak tindakan. Periksa manual.');
        }

        try {
            $profile = $this->reader->profileOf($router, $username);
        } catch (\Throwable $e) {
            report($e);

            return $this->out('unknown', 'Router tidak dapat dibaca. Coba lagi nanti.');
        }

        $verdict = self::decide((string) $action->kind, $profile, $normal, $isolation);

        if ($verdict === 'unknown') {
            return $this->out('unknown', "Profil akun di router ('{$profile}') tidak cocok dengan profil normal maupun isolir. Periksa manual.");
        }

        $by = $actor->name ?? 'Sinkron otomatis';
        $now = CarbonImmutable::now(InvoicePeriod::TZ);
        $pauseId = (int) ($ctx['pause_id'] ?? 0);

        return DB::transaction(function () use (
            $action, $pauseId, $verdict, $profile, $by, $now
        ) {
            $customer = Customer::withoutGlobalScopes()
                ->whereKey($action->customer_id)->lockForUpdate()->firstOrFail();
            $locked = CustomerNetworkAction::whereKey($action->id)
                ->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'uncertain') {
                return $this->out('skipped', 'Tindakan sudah diselesaikan.');
            }

            $pause = CustomerBillingPause::where('open_customer_id', $customer->id)
                ->lockForUpdate()->first();

            $when = CarbonImmutable::parse($locked->created_at)
                ->setTimezone(InvoicePeriod::TZ);

            $result = [
                'profile' => $profile,
                'verified_at' => $now->toIso8601String(),
                'reconciled' => true,
                'reconciled_by' => $by,
                'verdict' => $verdict,
            ];

            if ($verdict === 'not_applied') {
                $locked->update([
                    'status' => 'rejected',
                    'open_customer_id' => null,
                    'open_target_key' => null,
                    'router_result' => $result,
                    'finished_at' => now(),
                ]);

                return $this->out('not_applied', $locked->kind === 'restore'
                    ? 'Router masih memakai profil isolir. Buka isolir belum terjadi, silakan ulangi.'
                    : 'Router masih memakai profil normal. Isolir belum terjadi, silakan ulangi.');
            }

            if ($locked->kind === 'restore') {
                if (! $pause || (int) $pause->id !== $pauseId) {
                    return $this->out('unknown', 'Riwayat isolir berubah. Periksa manual.');
                }

                $resumeOn = max(
                    CarbonImmutable::parse($pause->paused_from)->format('Y-m-d'),
                    $when->format('Y-m-d')
                );

                $pause->update([
                    'open_customer_id' => null,
                    'resumed_on' => $resumeOn,
                    'resumed_at' => $when->setTimezone('UTC'),
                    'resumed_by' => $locked->actor_id,
                    'resumed_by_name' => $locked->actor_name,
                    'resume_reason' => $locked->reason,
                ]);
            } else {
                if ($pause) {
                    return $this->out('unknown', 'Jeda isolir sudah ada. Periksa manual.');
                }

                CustomerBillingPause::create([
                    'customer_id' => $customer->id,
                    'open_customer_id' => $customer->id,
                    'paused_from' => $when->startOfDay()->addDay()->format('Y-m-d'),
                    'isolated_at' => $when->setTimezone('UTC'),
                    'isolated_by' => $locked->actor_id,
                    'isolated_by_name' => $locked->actor_name,
                    'isolation_reason' => $locked->reason,
                ]);
            }

            $locked->update([
                'status' => 'succeeded',
                'open_customer_id' => null,
                'open_target_key' => null,
                'router_result' => $result,
                'finished_at' => now(),
            ]);

            return $this->out('applied', $locked->kind === 'restore'
                ? 'Profil normal terverifikasi di router. Status billing sudah disamakan.'
                : 'Profil isolir terverifikasi di router. Status billing sudah disamakan.');
        }, 3);
    }
}
