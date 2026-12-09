<?php

use App\Models\Olt;
use App\Models\OltOnu;
use App\Models\User;

beforeEach(function () {
    config(['wilayah.enforce' => true]);
});

function oltUntukScopeOnu(): Olt
{
    return Olt::query()->create([
        'name' => 'OLT Scope',
        'vendor' => 'cdata',
        'host' => '192.0.2.70',
        'snmp_port' => 161,
        'snmp_version' => '2c',
        'snmp_community' => 'public-test',
    ]);
}

function onuUntukScope(Olt $olt, int $index, string $name, ?int $customerId = null): void
{
    $onu = OltOnu::query()->create([
        'olt_id' => $olt->id,
        'snmp_index' => $index,
        'pon_port' => 1,
        'onu_number' => $index,
        'name' => $name,
        'mac' => '1c:25:e1:5b:83:'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
        'status_code' => 1,
        'rx_power' => -16.7,
        'synced_at' => now(),
    ]);

    if ($customerId !== null) {
        $onu->forceFill(['customer_id' => $customerId])->save();
    }
}

test('admin wilayah tidak melihat ONU tertaut ke pelanggan di luar akses maupun yang belum tertaut', function () {
    $olt = oltUntukScopeOnu();
    onuUntukScope($olt, 1, 'T.Rudy', 987654);
    onuUntukScope($olt, 2, 'Budi-BelumTertaut');

    $admin = User::factory()->create();
    $admin->olts()->attach($olt->id);

    $this->actingAs($admin)
        ->get(route('olts.index', ['olt' => $olt->id]))
        ->assertOk()
        ->assertDontSee('T.Rudy')
        ->assertDontSee('Budi-BelumTertaut')
        ->assertSee('Belum ada data ONU');
});

test('pencarian admin wilayah tidak membocorkan ONU di luar akses', function () {
    $olt = oltUntukScopeOnu();
    onuUntukScope($olt, 1, 'T.Rudy', 987654);

    $admin = User::factory()->create();
    $admin->olts()->attach($olt->id);

    $this->actingAs($admin)
        ->get(route('olts.index', ['olt' => $olt->id, 'q' => 'T.Rudy']))
        ->assertOk()
        ->assertDontSee("class='onu-table'", false)
        ->assertSee('Belum ada data ONU');
});

test('super admin tetap melihat semua ONU', function () {
    $olt = oltUntukScopeOnu();
    onuUntukScope($olt, 1, 'T.Rudy', 987654);
    onuUntukScope($olt, 2, 'Budi-BelumTertaut');

    $this->actingAs(User::factory()->create(['role' => 'super_admin']))
        ->get(route('olts.index', ['olt' => $olt->id]))
        ->assertOk()
        ->assertSee('T.Rudy')
        ->assertSee('Budi-BelumTertaut');
});
