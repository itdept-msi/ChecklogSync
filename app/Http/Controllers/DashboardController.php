<?php

namespace App\Http\Controllers;

use App\Models\SyncRun;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Throwable;

class DashboardController extends Controller
{
    public function index(): View
    {
        // Keep the React shell independent from database availability.
        return view('dashboard');
    }

    public function status(): JsonResponse
    {
        $checks = [];

        // Database aplikasi lokal (riwayat dan pengaturan ChecklogSync).
        try {
            DB::connection()->getPdo();
            $checks[] = [
                'key' => 'local_database',
                'label' => 'Database ChecklogSync',
                'status' => 'connected',
                'message' => 'Koneksi PostgreSQL lokal berhasil.',
            ];
        } catch (Throwable $exception) {
            report($exception);
            $checks[] = [
                'key' => 'local_database',
                'label' => 'Database ChecklogSync',
                'status' => 'error',
                'message' => 'Tidak dapat terhubung ke database aplikasi. Periksa DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, dan DB_PASSWORD.',
            ];
        }

        // Database sumber WDMS. Tidak boleh membuat endpoint status gagal total.
        $wdmsConfigured = filled(config('checklog.wdms_host'))
            && filled(config('checklog.wdms_database'))
            && filled(config('checklog.wdms_username'))
            && filled(config('checklog.wdms_password'));

        if (! $wdmsConfigured) {
            $checks[] = [
                'key' => 'wdms_database',
                'label' => 'Database WDMS',
                'status' => 'not_configured',
                'message' => 'Lengkapi WDMS_HOST, WDMS_DATABASE, WDMS_USERNAME, dan WDMS_PASSWORD.',
            ];
        } else {
            try {
                DB::connection('wdms')->getPdo();
                $checks[] = [
                    'key' => 'wdms_database',
                    'label' => 'Database WDMS',
                    'status' => 'connected',
                    'message' => 'Koneksi ke database sumber WDMS berhasil.',
                ];
            } catch (Throwable $exception) {
                report($exception);
                $checks[] = [
                    'key' => 'wdms_database',
                    'label' => 'Database WDMS',
                    'status' => 'error',
                    'message' => 'Koneksi ke database WDMS gagal. Periksa host, port, database, username, dan password WDMS.',
                ];
            }
        }

        // POST kosong hanya untuk menguji route + token; validasi payload diharapkan 422.
        $apiUrl = trim((string) config('checklog.securityapp_api_base_url'));
        $apiToken = (string) config('checklog.securityapp_api_token');
        if ($apiUrl === '' || $apiToken === '') {
            $checks[] = [
                'key' => 'securityapp_api',
                'label' => 'API SecurityApp',
                'status' => 'not_configured',
                'message' => 'Lengkapi SECURITYAPP_API_BASE_URL dan SECURITYAPP_API_TOKEN.',
            ];
        } else {
            try {
                $response = Http::acceptJson()
                    ->withToken($apiToken)
                    ->timeout(10)
                    ->post($apiUrl . config('checklog.securityapp_api_endpoint'), ['records' => []]);

                $apiStatus = match (true) {
                    $response->status() === 401 || $response->status() === 403 => 'auth_error',
                    $response->status() === 404 => 'error',
                    $response->status() === 422 => 'reachable',
                    default => $response->successful() ? 'reachable' : 'error',
                };

                $checks[] = [
                    'key' => 'securityapp_api',
                    'label' => 'API SecurityApp',
                    'status' => $apiStatus,
                    'message' => $apiStatus === 'reachable'
                        ? 'Endpoint integrasi merespons dan token diterima.'
                        : 'Pemeriksaan endpoint integrasi gagal (HTTP ' . $response->status() . ').',
                ];
            } catch (Throwable $exception) {
                report($exception);
                $checks[] = [
                    'key' => 'securityapp_api',
                    'label' => 'API SecurityApp',
                    'status' => 'error',
                    'message' => 'API tidak dapat dijangkau. Periksa URL dan koneksi jaringan.',
                ];
            }
        }

        $ready = collect($checks)->every(fn (array $check) => in_array($check['status'], ['connected', 'reachable'], true));

        return response()->json([
            'ready' => $ready,
            'checks' => $checks,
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

    public function sync(\\App\\Services\\ChecklogSyncService $service): JsonResponse
    {
        $run = SyncRun::query()->create([
            'started_at' => now(),
            'status' => 'running',
            'message' => 'Sinkronisasi Laravel langsung dimulai.',
        ]);

        try {
            $result = $service->run();
            $run->update([
                'finished_at' => now(),
                'status' => ((int) ($result['failed'] ?? 0)) > 0 ? 'partial' : 'success',
                'found' => (int) ($result['found'] ?? 0),
                'sent' => (int) ($result['sent'] ?? 0),
                'failed' => (int) ($result['failed'] ?? 0),
                'message' => $result['message'] ?? 'Sinkronisasi selesai.',
            ]);

            return response()->json([
                'ok' => true,
                'run_id' => $run->id,
                'result' => $result,
                'message' => $result['message'] ?? 'Sinkronisasi selesai.',
            ]);
        } catch (Throwable $exception) {
            report($exception);
            $run->update([
                'finished_at' => now(),
                'status' => 'failed',
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'run_id' => $run->id,
                'message' => $exception->getMessage(),
            ], 500);
        }
    }

namespace App\Http\Controllers;

use App\Models\SyncRun;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Throwable;

class DashboardController extends Controller
{
    public function index(): View
    {
        // Keep the React shell independent from database availability.
        return view('dashboard');
    }

    public function status(): JsonResponse
    {
        $checks = [];

        // Database aplikasi lokal (riwayat dan pengaturan ChecklogSync).
        try {
            DB::connection()->getPdo();
            $checks[] = [
                'key' => 'local_database',
                'label' => 'Database ChecklogSync',
                'status' => 'connected',
                'message' => 'Koneksi PostgreSQL lokal berhasil.',
            ];
        } catch (Throwable $exception) {
            report($exception);
            $checks[] = [
                'key' => 'local_database',
                'label' => 'Database ChecklogSync',
                'status' => 'error',
                'message' => 'Tidak dapat terhubung ke database aplikasi. Periksa DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, dan DB_PASSWORD.',
            ];
        }

        // Database sumber WDMS. Tidak boleh membuat endpoint status gagal total.
        $wdmsConfigured = filled(config('checklog.wdms_host'))
            && filled(config('checklog.wdms_database'))
            && filled(config('checklog.wdms_username'))
            && filled(config('checklog.wdms_password'));

        if (! $wdmsConfigured) {
            $checks[] = [
                'key' => 'wdms_database',
                'label' => 'Database WDMS',
                'status' => 'not_configured',
                'message' => 'Lengkapi WDMS_HOST, WDMS_DATABASE, WDMS_USERNAME, dan WDMS_PASSWORD.',
            ];
        } else {
            try {
                DB::connection('wdms')->getPdo();
                $checks[] = [
                    'key' => 'wdms_database',
                    'label' => 'Database WDMS',
                    'status' => 'connected',
                    'message' => 'Koneksi ke database sumber WDMS berhasil.',
                ];
            } catch (Throwable $exception) {
                report($exception);
                $checks[] = [
                    'key' => 'wdms_database',
                    'label' => 'Database WDMS',
                    'status' => 'error',
                    'message' => 'Koneksi ke database WDMS gagal. Periksa host, port, database, username, dan password WDMS.',
                ];
            }
        }

        // POST kosong hanya untuk menguji route + token; validasi payload diharapkan 422.
        $apiUrl = trim((string) config('checklog.securityapp_api_base_url'));
        $apiToken = (string) config('checklog.securityapp_api_token');
        if ($apiUrl === '' || $apiToken === '') {
            $checks[] = [
                'key' => 'securityapp_api',
                'label' => 'API SecurityApp',
                'status' => 'not_configured',
                'message' => 'Lengkapi SECURITYAPP_API_BASE_URL dan SECURITYAPP_API_TOKEN.',
            ];
        } else {
            try {
                $response = Http::acceptJson()
                    ->withToken($apiToken)
                    ->timeout(10)
                    ->post($apiUrl . config('checklog.securityapp_api_endpoint'), ['records' => []]);

                $apiStatus = match (true) {
                    $response->status() === 401 || $response->status() === 403 => 'auth_error',
                    $response->status() === 404 => 'error',
                    $response->status() === 422 => 'reachable',
                    default => $response->successful() ? 'reachable' : 'error',
                };

                $checks[] = [
                    'key' => 'securityapp_api',
                    'label' => 'API SecurityApp',
                    'status' => $apiStatus,
                    'message' => $apiStatus === 'reachable'
                        ? 'Endpoint integrasi merespons dan token diterima.'
                        : 'Pemeriksaan endpoint integrasi gagal (HTTP ' . $response->status() . ').',
                ];
            } catch (Throwable $exception) {
                report($exception);
                $checks[] = [
                    'key' => 'securityapp_api',
                    'label' => 'API SecurityApp',
                    'status' => 'error',
                    'message' => 'API tidak dapat dijangkau. Periksa URL dan koneksi jaringan.',
                ];
            }
        }

        $ready = collect($checks)->every(fn (array $check) => in_array($check['status'], ['connected', 'reachable'], true));

        return response()->json([
            'ready' => $ready,
            'checks' => $checks,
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

    public function sync(\\App\\Services\\ChecklogSyncService $service): JsonResponse
    {
        $run = SyncRun::query()->create([
            'started_at' => now(),
            'status' => 'running',
            'message' => 'Sinkronisasi Laravel langsung dimulai.',
        ]);

        try {
            $result = $service->run();
            $failed = (int) ($result['failed'] ?? 0);
            $run->update([
                'finished_at' => now(),
                'status' => $failed > 0 ? 'partial' : 'success',
                'found' => (int) ($result['found'] ?? 0),
                'sent' => (int) ($result['sent'] ?? 0),
                'failed' => $failed,
                'message' => $result['message'] ?? 'Sinkronisasi selesai.',
            ]);

            return response()->json([
                'ok' => true,
                'run_id' => $run->id,
                'result' => $result,
                'message' => $result['message'] ?? 'Sinkronisasi selesai.',
            ]);
        } catch (\\Throwable $exception) {
            report($exception);
            $run->update([
                'finished_at' => now(),
                'status' => 'failed',
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'run_id' => $run->id,
                'message' => $exception->getMessage(),
            ], 500);
        }
    }

}
