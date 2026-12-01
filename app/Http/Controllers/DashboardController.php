<?php

namespace App\\Http\\Controllers;

use App\\Models\\SyncRun;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\View\\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        // The React shell must render independently from database availability.
        // Dashboard data is loaded asynchronously through the API endpoints.
        return view('dashboard');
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

    public function scheduleSettings(): JsonResponse
    {
        $settings = DB::table('sync_settings')->where('id', 1)->first();
        $stored = json_decode($settings->run_times ?? '["07:30","15:30","23:30"]', true) ?: [];
        $defaults = ['Sinkronisasi pertama', 'Sinkronisasi kedua', 'Sinkronisasi ketiga'];
        $schedules = array_values(array_map(
            fn ($item, $index) => is_string($item)
                ? ['time' => $item, 'description' => $defaults[$index] ?? 'Sinkronisasi']
                : ['time' => $item['time'] ?? '', 'description' => $item['description'] ?? ($defaults[$index] ?? 'Sinkronisasi')],
            $stored,
            array_keys($stored)
        ));

        return response()->json([
            'enabled' => (bool) ($settings->enabled ?? true),
            'run_times' => $schedules,
            'timezone' => 'Asia/Jakarta',
        ]);
    }

    public function updateScheduleSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'run_times' => ['required', 'array', 'size:3'],
            'run_times.*.time' => ['required', 'date_format:H:i', 'distinct'],
            'run_times.*.description' => ['required', 'string', 'max:100'],
        ]);

        $schedules = $validated['run_times'];
        usort($schedules, fn ($a, $b) => strcmp($a['time'], $b['time']));

        DB::table('sync_settings')->updateOrInsert(
            ['id' => 1],
            [
                'enabled' => $validated['enabled'],
                'run_times' => json_encode($schedules),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return response()->json([
            'ok' => true,
            'message' => 'Pengaturan jadwal berhasil disimpan.',
            'enabled' => (bool) $validated['enabled'],
            'run_times' => $schedules,
            'timezone' => 'Asia/Jakarta',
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
