<?php

namespace App\Http\Controllers;

use App\Models\SyncRun;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        return view('dashboard', [
            'runs' => SyncRun::query()->latest()->limit(50)->get(),
        ]);
    }

    public function status(): JsonResponse
    {
        $missing = [];
        foreach ([
            'WDMS_HOST', 'WDMS_DATABASE', 'WDMS_USERNAME', 'WDMS_PASSWORD',
            'SECURITYAPP_API_BASE_URL', 'SECURITYAPP_API_TOKEN',
        ] as $key) {
            if (blank(config("checklog.".strtolower($key)))) {
                $missing[] = $key;
            }
        }

        return response()->json([
            'ready' => $missing === [],
            'configuration_issues' => $missing,
            'sync_engine' => 'pending_existing_script_integration',
        ]);
    }

    public function logs(): JsonResponse
    {
        return response()->json([
            'items' => SyncRun::query()->latest()->limit(100)->get(),
        ]);
    }

    public function sync(): JsonResponse
    {
        $run = SyncRun::query()->create([
            'started_at' => now(),
            'status' => 'needs_setup',
            'message' => 'Mesin sinkronisasi belum diintegrasikan dengan script Python lama.',
        ]);

        return response()->json([
            'ok' => false,
            'run_id' => $run->id,
            'message' => 'Integrasi belum dipasang. Belum ada data yang dikirim.',
        ], 501);
    }
}
