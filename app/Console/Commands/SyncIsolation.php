<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\CustomerBillingPause;
use App\Models\CustomerNetworkAction;
use App\Models\NetworkRouter;
use App\Models\User;
use App\Services\CustomerIsolation;
use App\Services\InvoicePeriod;
use App\Services\PppoeImportIsolation;
use App\Services\RouterSecretReader;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SyncIsolation extends Command
{
    protected $signature = 'isolation:sync {--commit : Simpan perubahan} {--detail : Tampilkan alasan dilewati}';

    protected $description = 'Samakan status isolir billing dengan profil PPP di MikroTik';

    public function handle(RouterSecretReader $reader, PppoeImportIsolation $adopt): int
    {
        if (! CustomerIsolation::available()) {
            $this->warn('Fitur isolir belum aktif.');

            return self::SUCCESS;
        }

        $actor = User::where('role', 'admin')->orderBy('id')->first();
        if (! $actor) {
            $this->error('Tidak ada akun admin.');

            return self::FAILURE;
        }

        $commit = (bool) $this->option('commit');
        $stat = ['dicatat' => 0, 'dibuka' => 0, 'menunggu' => 0, 'dilewati' => 0, 'router_gagal' => 0, 'error' => 0];

        $routers = NetworkRouter::where('isolation_method', 'ppp_profile')
            ->whereNotNull('isolation_profile')->where('isolation_profile', '!=', '')->get();

        foreach ($routers as $router) {
            try {
                $secrets = $reader->read($router);
            } catch (\Throwable $e) {
                report($e);
                $stat['router_gagal']++;
                $this->warn("Router {$router->name}: gagal dibaca, dilewati.");

                continue;
            }

            $byName = [];
            foreach ($secrets as $s) {
                $byName[$s['username']][] = $s;
            }

            $customers = Customer::withoutGlobalScopes()->whereNull('deleted_at')
                ->where('network_router_id', $router->id)
                ->where('service_type', 'pppoe')->where('service_status', 'active')
                ->whereNotNull('pppoe_username')
                ->with(['package', 'billingPause', 'networkAction'])->get();

            foreach ($customers as $c) {
                $rows = $byName[$c->pppoe_username] ?? [];
                if (count($rows) !== 1 || $rows[0]['disabled'] || $c->networkAction) {
                    $stat['dilewati']++;
                    $this->option('detail') && $this->line("[lewat] {$c->code} {$c->pppoe_username}: ".(count($rows) !== 1 ? 'akun MikroTik '.count($rows) : ($rows[0]['disabled'] ? 'disabled' : 'tindakan terbuka')));
                    $this->option('detail') && $this->line("[lewat] {$c->code} {$c->pppoe_username}: ".(count($rows) !== 1 ? 'akun MikroTik '.count($rows) : ($rows[0]['disabled'] ? 'disabled' : 'tindakan terbuka')));

                    continue;
                }

                $isolated = $rows[0]['profile'] === $router->isolation_profile;
                $pause = $c->billingPause;

                if ($isolated && ! $pause) {
                    $state = 'isolasi';
                } elseif (! $isolated && $pause) {
                    $normal = (string) ($c->package?->routers()
                        ->where('network_routers.id', $router->id)->first()?->pivot?->normal_profile ?? '');
                    if ($normal === '' || $rows[0]['profile'] !== $normal) {
                        $stat['dilewati']++;
                        $this->option('detail') && $this->line("[lewat] {$c->code} {$c->pppoe_username}: profil '{$rows[0]['profile']}' tidak cocok dengan profil normal '{$normal}'");
                        $this->option('detail') && $this->line("[lewat] {$c->code} {$c->pppoe_username}: profil '{$rows[0]['profile']}' tidak cocok dengan profil normal '{$normal}'");

                        continue;
                    }
                    $state = 'buka';
                } else {
                    Cache::forget("isolation-sync:{$c->id}:isolasi");
                    Cache::forget("isolation-sync:{$c->id}:buka");

                    continue;
                }

                if (! $commit) {
                    $this->line("[uji] {$c->code} {$c->pppoe_username}: $state");
                    $stat[$state === 'isolasi' ? 'dicatat' : 'dibuka']++;

                    continue;
                }

                $key = "isolation-sync:{$c->id}:$state";
                if (! Cache::has($key)) {
                    Cache::put($key, 1, now()->addMinutes(30));
                    $stat['menunggu']++;

                    continue;
                }
                Cache::forget($key);

                try {
                    if ($state === 'isolasi') {
                        $adopt->record($c, $actor) && $stat['dicatat']++;
                    } else {
                        $this->resume($c, $router, $rows[0]['profile']) && $stat['dibuka']++;
                    }
                } catch (\Throwable $e) {
                    report($e);
                    $stat['error']++;
                }
            }
        }

        $this->info(($commit ? '[SIMPAN] ' : '[UJI] ').json_encode($stat));

        return self::SUCCESS;
    }

    private function resume(Customer $customer, NetworkRouter $router, string $profile): bool
    {
        return DB::transaction(function () use ($customer, $router, $profile) {
            $locked = Customer::withoutGlobalScopes()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            if (CustomerNetworkAction::where('open_customer_id', $locked->id)->exists()) {
                return false;
            }

            $pause = CustomerBillingPause::where('open_customer_id', $locked->id)->lockForUpdate()->first();
            if (! $pause) {
                return false;
            }

            $now = CarbonImmutable::now(InvoicePeriod::TZ);
            $resumeOn = max($pause->paused_from->format('Y-m-d'), $now->format('Y-m-d'));
            $reason = 'Sinkronisasi MikroTik: profil akun kembali ke profil normal.';

            $pause->update([
                'open_customer_id' => null,
                'resumed_on' => $resumeOn,
                'resumed_at' => $now->setTimezone('UTC'),
                'resumed_by' => null,
                'resumed_by_name' => 'Sinkron MikroTik',
                'resume_reason' => $reason,
            ]);

            CustomerNetworkAction::create([
                'request_key' => (string) Str::uuid(),
                'customer_id' => $locked->id,
                'open_customer_id' => null,
                'open_target_key' => null,
                'kind' => 'sync_restore',
                'status' => 'succeeded',
                'actor_id' => null,
                'actor_name' => 'Sinkron MikroTik',
                'reason' => $reason,
                'context' => [
                    'router_id' => $router->id,
                    'username' => $locked->pppoe_username,
                    'pause_id' => $pause->id,
                ],
                'router_result' => ['profile' => $profile, 'verified_at' => $now->toIso8601String()],
                'finished_at' => now(),
            ]);

            return true;
        });
    }
}
