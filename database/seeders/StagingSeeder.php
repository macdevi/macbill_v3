<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\InvoicePeriod;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Data uji khusus staging: satu super admin, satu router palsu, satu paket,
 * dua pelanggan PPPoE dengan invoice. TIDAK boleh dijalankan di produksi.
 */
class StagingSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'staging'])) {
            $this->command?->error('STOP: StagingSeeder hanya untuk APP_ENV local atau staging.');

            return;
        }

        if (User::where('username', 'admin-staging')->exists()) {
            $this->command?->warn('Data staging sudah ada. Tidak ada yang diubah.');

            return;
        }

        $stamp = now();
        $adminPassword = Str::password(16, symbols: false);

        $admin = new User;
        $admin->forceFill([
            'name' => 'Admin Staging',
            'username' => 'admin-staging',
            'email' => 'admin-staging@macdev.my.id',
            'password' => $adminPassword,
            'role' => 'super_admin',
            'is_active' => true,
            'email_verified_at' => $stamp,
        ])->save();

        $wilayah = Wilayah::firstOrCreate(
            ['code' => 'UTAMA'],
            ['name' => 'Utama']
        );

        // Alamat 192.0.2.1 (TEST-NET) sengaja tidak bisa dijangkau.
        $routerId = DB::table('network_routers')->insertGetId([
            'name' => 'Router staging (tidak terhubung)',
            'host' => '192.0.2.1',
            'port' => 8728,
            'use_tls' => false,
            'username' => 'staging-only',
            'password' => Crypt::encryptString('staging-only-not-real'),
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);

        DB::table('network_router_wilayah')->insert([
            'wilayah_id' => $wilayah->id,
            'network_router_id' => $routerId,
        ]);

        $packageId = DB::table('internet_packages')->insertGetId([
            'name' => 'Paket staging 10 Mbps',
            'monthly_price' => 150000,
            'service_type' => 'pppoe',
            'is_active' => true,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);

        $rows = [];

        foreach ([
            ['Budi Uji Staging', 'stg-budi', [0, 1]],
            ['Sari Uji Staging', 'stg-sari', [0]],
        ] as [$name, $pppoe, $months]) {
            $password = Str::password(10, symbols: false);

            $id = DB::table('customers')->insertGetId([
                'name' => $name,
                'whatsapp' => null,
                'service_type' => 'pppoe',
                'network_router_id' => $routerId,
                'internet_package_id' => $packageId,
                'pppoe_username' => $pppoe,
                'pppoe_password' => Crypt::encryptString($password),
                'wilayah_id' => $wilayah->id,
                'started_at' => InvoicePeriod::today()->subMonths(2)->format('Y-m-d'),
                'due_day' => 10,
                'service_status' => 'active',
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]);

            $customer = Customer::findOrFail($id);

            foreach ($months as $monthsAgo) {
                $this->invoice($customer, 150000, $monthsAgo);
            }

            $rows[] = [$customer->code, $password, count($months).' invoice'];
        }

        $this->command?->info('Login admin: admin-staging / '.$adminPassword);
        $this->command?->table(['Kode pelanggan', 'Password PPPoE', 'Invoice'], $rows);
        $this->command?->warn('Catat sekarang. Password tidak ditampilkan lagi.');
    }

    private function invoice(Customer $customer, int $total, int $monthsAgo): void
    {
        $period = InvoicePeriod::today()->startOfMonth()->subMonths($monthsAgo);

        Invoice::create([
            'number' => 'STG-'.Str::upper(Str::random(10)),
            'active_period_key' => null,
            'customer_id' => $customer->id,
            'source' => 'manual',
            'customer_name' => $customer->name,
            'customer_code' => $customer->code,
            'issued_on' => $period->format('Y-m-d'),
            'due_on' => $period->addDays(9)->format('Y-m-d'),
            'period_start' => $period->format('Y-m-d'),
            'period_end' => $period->endOfMonth()->format('Y-m-d'),
            'price' => $total,
            'net' => $total,
            'tax' => 0,
            'total' => $total,
            'paid_amount' => 0,
            'status' => 'unpaid',
            'snapshot' => [
                'customer_name' => $customer->name,
                'customer_code' => $customer->code,
                'total' => $total,
            ],
        ]);
    }
}
