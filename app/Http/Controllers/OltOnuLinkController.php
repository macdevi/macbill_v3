<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\NetworkRouter;
use App\Models\Olt;
use App\Models\OltOnu;
use App\Services\OnuCustomerLinker;
use App\Services\OnuPppoeMatcher;
use App\Services\PppoeActiveReader;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class OltOnuLinkController extends Controller
{
    public function apply(Request $request, Olt $olt, PppoeActiveReader $reader, OnuPppoeMatcher $matcher, OnuCustomerLinker $linker): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        abort_unless(in_array($olt->vendor, Olt::ONU_VENDORS, true), 404);

        $back = redirect()->route('olts.onus.pppoe', ['olt' => $olt->id]);
        $routers = NetworkRouter::query()->orderBy('name')->get();

        if ($routers->isEmpty()) {
            return $back->with('error', 'Belum ada router MikroTik terdaftar, jadi tidak ada yang ditautkan.');
        }

        $sessions = [];
        $failed = [];

        foreach ($routers as $router) {
            try {
                foreach ($reader->read($router) as $session) {
                    $sessions[] = $session + ['router' => $router->name];
                }
            } catch (Throwable $ignored) {
                $failed[] = $router->name;
            }
        }

        if ($failed !== []) {
            return $back->with('error', 'Router berikut belum terbaca: '.implode(', ', $failed).'. Penautan dibatalkan agar tidak salah cocok.');
        }

        $onus = OltOnu::query()
            ->where('olt_id', $olt->id)
            ->orderBy('pon_port')
            ->orderBy('onu_number')
            ->get();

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

        $byUsername = $names === []
            ? []
            : Customer::query()
                ->whereIn('pppoe_username', $names)
                ->get(['id', 'pppoe_username'])
                ->groupBy('pppoe_username')
                ->map(fn ($group): array => $group->pluck('id')->map(fn ($id): int => (int) $id)->all())
                ->all();

        $current = OltOnu::query()->whereNotNull('customer_id')->pluck('customer_id', 'id')->all();

        if ($current !== []) {
            $existing = Customer::query()
                ->whereIn('id', array_values($current))
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $current = array_filter(
                $current,
                fn ($customerId): bool => in_array((int) $customerId, $existing, true),
            );
        }

        $plan = $linker->plan($result['rows'], $byUsername, $current);
        $detail = $this->skippedText($plan['skipped']);

        if ($plan['links'] === []) {
            return $back->with('status', 'Tidak ada ONU baru yang bisa ditautkan.'.$detail);
        }

        $actor = (string) $request->user()->name;
        $now = now();

        try {
            DB::transaction(function () use ($plan, $olt, $actor, $now): void {
                foreach ($plan['links'] as $onuId => $customerId) {
                    OltOnu::query()
                        ->where('id', $onuId)
                        ->where('olt_id', $olt->id)
                        ->update([
                            'customer_id' => $customerId,
                            'linked_by' => $actor,
                            'link_source' => 'manual',
                            'linked_at' => $now,
                        ]);
                }
            });
        } catch (QueryException $ignored) {
            return $back->with('error', 'Penautan gagal karena ada pelanggan yang sudah dipakai ONU lain. Tidak ada yang disimpan.');
        }

        return $back->with('status', count($plan['links']).' ONU ditautkan ke pelanggan.'.$detail);
    }

    public function unlink(Request $request, Olt $olt, OltOnu $onu): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
        abort_unless((int) $onu->olt_id === (int) $olt->id, 404);

        $onu->forceFill([
            'customer_id' => null,
            'linked_by' => null,
            'link_source' => null,
            'linked_at' => null,
        ])->save();

        return redirect()
            ->route('olts.onus.pppoe', ['olt' => $olt->id])
            ->with('status', 'Tautan ONU ke pelanggan dilepas.');
    }

    /**
     * @param  array<string, int>  $skipped
     */
    private function skippedText(array $skipped): string
    {
        $parts = [];

        foreach (OnuCustomerLinker::SKIP_LABELS as $key => $label) {
            if (($skipped[$key] ?? 0) > 0) {
                $parts[] = $skipped[$key].' '.$label;
            }
        }

        return $parts === [] ? '' : ' Dilewati: '.implode(', ', $parts).'.';
    }
}
