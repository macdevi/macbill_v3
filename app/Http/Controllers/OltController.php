<?php

namespace App\Http\Controllers;

use App\Models\Olt;
use App\Models\Scopes\WilayahScope;
use App\Models\Wilayah;
use App\Services\OltOnuListing;
use App\Services\OltSnmpReader;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class OltController extends Controller
{
    public function index(Request $request, OltOnuListing $listing): View
    {
        $olts = Olt::query()->with('wilayah')->orderBy('name')->get();
        $active = $olts->firstWhere('id', $request->integer('olt')) ?? $olts->first();

        $allowed = WilayahScope::allowedIds();
        $areas = Wilayah::query()->orderBy('name');
        if ($allowed !== null) {
            $areas->whereIn('id', $allowed);
        }

        return view('olts.index', [
            'olts' => $olts,
            'active' => $active,
            'areas' => $areas->get(),
            'onu' => $active !== null && in_array($active->vendor, Olt::ONU_VENDORS, true)
                ? $listing->for($active, $request)
                : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->persist($request, new Olt);
    }

    public function update(Request $request, Olt $olt): RedirectResponse
    {
        return $this->persist($request, $olt);
    }

    public function destroy(Olt $olt): RedirectResponse
    {
        $name = $olt->name;
        $olt->delete();

        return redirect()->route('olts.index')
            ->with('status', 'Data OLT '.$name.' dihapus dari aplikasi.');
    }

    public function status(Olt $olt, OltSnmpReader $reader): RedirectResponse
    {
        try {
            $result = ['ok' => true] + $reader->read($olt);
        } catch (Throwable $ignored) {
            $result = [
                'ok' => false,
                'message' => 'OLT belum dapat dibaca lewat SNMP. Periksa IP, port UDP, community, dan izin SNMP pada perangkat.',
            ];
        }

        $result['olt_id'] = $olt->id;
        $result['checked_at'] = now()->toIso8601String();

        return redirect()->route('olts.index', ['olt' => $olt->id])->with('olt_status', $result);
    }

    private function persist(Request $request, Olt $olt): RedirectResponse
    {
        $scoped = WilayahScope::allowedIds() !== null;

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:100'],
            'vendor' => ['required', Rule::in(array_keys(Olt::VENDORS))],
            'host' => [
                'required', 'string', 'max:253',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $valid = filter_var($value, FILTER_VALIDATE_IP)
                        || filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME);
                    if (! $valid) {
                        $fail('Isi alamat IP atau hostname saja, tanpa protokol dan port.');
                    }
                },
            ],
            'snmp_port' => ['required', 'integer', 'between:1,65535'],
            'snmp_version' => ['required', 'in:1,2c'],
            'snmp_community' => [
                $olt->exists ? 'nullable' : 'required',
                'string', 'max:255',
            ],
            'pon_ports' => ['nullable', 'integer', 'between:1,128'],
            'wilayah_id' => [
                $scoped ? 'required' : 'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $allowed = WilayahScope::allowedIds();
                    $valid = Wilayah::query()->whereKey($value)->exists()
                        && ($allowed === null || in_array((int) $value, $allowed, true));
                    if (! $valid) {
                        $fail('Wilayah tidak valid atau di luar akses Anda.');
                    }
                },
            ],
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput($request->except(['snmp_community', '_token', '_method']));
        }

        $data = $validator->validated();

        if ($olt->exists && ! $request->filled('snmp_community')) {
            unset($data['snmp_community']);
        }

        $isNew = ! $olt->exists;
        $olt->fill($data);

        if (! $isNew && $olt->isDirty(['vendor', 'host', 'snmp_port'])) {
            $olt->needs_resync = true;
        }

        $olt->save();

        $actor = $request->user();
        if ($isNew && $actor !== null && ! $actor->isSuperAdmin()) {
            $olt->users()->syncWithoutDetaching([$actor->id]);
        }

        return redirect()->route('olts.index', ['olt' => $olt->id])
            ->with('status', 'Data OLT '.$olt->name.' disimpan. Koneksi SNMP belum diuji.');
    }
}
