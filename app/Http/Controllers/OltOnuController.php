<?php

namespace App\Http\Controllers;

use App\Models\Olt;
use App\Models\OltOnu;
use App\Services\OltOnuListing;
use App\Services\OltOnuSynchronizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OltOnuController extends Controller
{
    public function index(Olt $olt): RedirectResponse
    {
        return redirect()->route('olts.index', ['olt' => $olt->id]);
    }

    public function table(Request $request, Olt $olt, OltOnuListing $listing): View
    {
        return view('olts._onu-live', $listing->for($olt, $request));
    }

    public function sync(Request $request, Olt $olt, OltOnuSynchronizer $synchronizer): JsonResponse
    {
        $result = $synchronizer->sync($olt, $request->boolean('force'));

        $status = $result['http'];
        unset($result['http']);

        return response()->json($result, $status);
    }

    public function clear(Request $request, Olt $olt): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        DB::transaction(function () use ($olt): void {
            OltOnu::query()->where('olt_id', $olt->id)->delete();

            $olt->forceFill([
                'empty_suspect' => false,
                'needs_resync' => false,
                'last_sync_error' => null,
                'last_sync_count' => 0,
            ])->save();
        });

        return redirect()
            ->route('olts.index', ['olt' => $olt->id])
            ->with('status', 'Data ONU OLT '.$olt->name.' dikosongkan. Data baru muncul setelah sinkron berikutnya.');
    }
}
