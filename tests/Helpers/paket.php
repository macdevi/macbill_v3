<?php

use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\NetworkRouter;
use App\Models\User;
use App\Services\CustomerPppActionGateway;
use App\Services\InvoicePeriod;
use App\Services\IsolationRouterReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

function paketRouter(string $name = 'Router uji'): int
{
    return DB::table('network_routers')->insertGetId([
        'name' => $name,
        'host' => '192.0.2.1',
        'port' => 8728,
        'use_tls' => false,
        'username' => 'test-only',
        'password' => Crypt::encryptString('test-only-not-real'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function paketBuat(string $name, int $price, string $type = 'pppoe', bool $active = true, array $profiles = []): int
{
    $id = DB::table('internet_packages')->insertGetId([
        'name' => $name,
        'monthly_price' => $price,
        'service_type' => $type,
        'is_active' => $active,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    foreach ($profiles as $routerId => $profile) {
        DB::table('internet_package_router')->insert([
            'internet_package_id' => $id,
            'network_router_id' => $routerId,
            'normal_profile' => $profile,
        ]);
    }

    return $id;
}

function paketTawarkan(int $packageId, int $routerId): void
{
    DB::table('package_offers')->insert([
        'internet_package_id' => $packageId,
        'network_router_id' => $routerId,
    ]);
}

function paketPelanggan(int $routerId, int $packageId, string $type = 'pppoe', array $extra = []): Customer
{
    static $counter = 0;
    $counter++;

    $id = DB::table('customers')->insertGetId(array_replace([
        'name' => 'Pelanggan Uji '.$counter,
        'whatsapp' => null,
        'service_type' => $type,
        'network_router_id' => $routerId,
        'internet_package_id' => $packageId,
        'pppoe_username' => $type === 'pppoe' ? 'uji-'.$counter : null,
        'static_ip' => $type === 'static' ? '198.51.100.'.$counter : null,
        'started_at' => InvoicePeriod::today()->format('Y-m-d'),
        'due_day' => 10,
        'invoice_day' => 15,
        'service_status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ], $extra));

    return Customer::withoutGlobalScopes()->findOrFail($id);
}

function paketAdmin(): User
{
    return User::factory()->create(['role' => 'super_admin']);
}

function paketSesiPortal(Customer $customer): array
{
    return ['portal_customer_id' => $customer->id, 'portal_last_activity' => time()];
}

function paketSkenarioPortal(): array
{
    $router = paketRouter();
    $sekarang = paketBuat('Sekarang', 100000, 'pppoe', true, [$router => 'p-now']);
    $naik = paketBuat('Naik', 200000, 'pppoe', true, [$router => 'p-up']);
    $lain = paketBuat('Tidak ditawarkan', 300000, 'pppoe', true, [$router => 'p-x']);
    paketTawarkan($naik, $router);

    return [paketPelanggan($router, $sekarang), $naik, $lain];
}

function paketSkenarioJadwal(string $profilLama = 'p-lama', string $profilBaru = 'p-baru'): array
{
    $router = paketRouter();
    $lama = paketBuat('Paket Lama', 100000, 'pppoe', true, [$router => $profilLama]);
    $baru = paketBuat('Paket Baru', 200000, 'pppoe', true, [$router => $profilBaru]);
    $pelanggan = paketPelanggan($router, $lama);
    $permintaan = CustomerRequest::create([
        'customer_id' => $pelanggan->id,
        'type' => 'package_change',
        'status' => 'approved',
        'current_package_id' => $lama,
        'requested_package_id' => $baru,
        'effective_from' => InvoicePeriod::today()->subDay()->toDateString(),
    ]);

    return [$pelanggan, $permintaan, $lama, $baru];
}

function paketGatewayPalsu(string $mode = 'ok'): CustomerPppActionGateway
{
    return new class($mode) extends CustomerPppActionGateway
    {
        public int $calls = 0;

        public function __construct(private string $mode) {}

        public function change(
            NetworkRouter $router,
            string $username,
            string $expectedProfile,
            string $targetProfile,
            callable $beforeWrite
        ): array {
            $this->calls++;

            if ($this->mode === 'before') {
                throw new RuntimeException('Router tidak terjangkau.');
            }

            $beforeWrite([
                'account_id' => '*1',
                'username' => $username,
                'from_profile' => $expectedProfile,
                'to_profile' => $targetProfile,
                'session_count' => 0,
            ]);

            if ($this->mode === 'after') {
                throw new RuntimeException('Hasil belum pasti.');
            }

            return [
                'profile' => $targetProfile,
                'reset_sessions' => 0,
                'verified_at' => CarbonImmutable::now(InvoicePeriod::TZ)->toIso8601String(),
            ];
        }
    };
}

function paketPembacaPalsu(string $profile): IsolationRouterReader
{
    return new class($profile) extends IsolationRouterReader
    {
        public function __construct(private string $profile) {}

        public function profileOf(NetworkRouter $router, string $username): string
        {
            return $this->profile;
        }
    };
}
