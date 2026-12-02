<?php

namespace App\Http\Controllers;

use App\Models\SyncRun;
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

        // Login memakai akun integrasi, lalu validasi bearer token melalui GET /api/me.
        $apiUrl = trim((string) config('checklog.securityapp_api_base_url'));
        $apiUsername = (string) config('checklog.securityapp_api_username');
        $apiPassword = (string) config('checklog.securityapp_api_password');
        if ($apiUrl === '' || $apiUsername === '' || $apiPassword === '') {
            $checks[] = [
                'key' => 'securityapp_api',
                'label' => 'API SecurityApp',
                'status' => 'not_configured',
                'message' => 'Lengkapi SECURITYAPP_API_BASE_URL, SECURITYAPP_API_USERNAME, dan SECURITYAPP_API_PASSWORD.',
            ];
        } else {
            try {
                $loginResponse = Http::acceptJson()
                    ->asJson()
                    ->connectTimeout(10)
                    ->timeout(15)
                    ->post($apiUrl . config('checklog.securityapp_api_login_endpoint'), [
                        'username' => $apiUsername,
                        'password' => $apiPassword,
                    ]);

                if (! $loginResponse->successful() || ! filled($loginResponse->json('token'))) {
                    $status = in_array($loginResponse->status(), [401, 403], true) ? 'auth_error' : 'error';
                    $message = $status === 'auth_error'
                        ? 'Login akun integrasi ditolak. Periksa username, password, status akun, dan pengaturan sertifikat perangkat.'
                        : 'Login ke SecurityApp gagal (HTTP ' . $loginResponse->status() . ').';
                } else {
                    $token = (string) $loginResponse->json('token');
                    $meResponse = Http::acceptJson()
                        ->withToken($token)
                        ->connectTimeout(10)
                        ->timeout(15)
                        ->get($apiUrl . config('checklog.securityapp_api_me_endpoint'));

                    $status = $meResponse->successful() ? 'reachable' : (in_array($meResponse->status(), [401, 403], true) ? 'auth_error' : 'error');
                    $message = $status === 'reachable'
                        ? 'Login berhasil dan token API SecurityApp valid.'
                        : 'Verifikasi token API SecurityApp gagal (HTTP ' . $meResponse->status() . ').';
                }

                $checks[] = [
                    'key' => 'securityapp_api',
                    'label' => 'API SecurityApp',
                    'status' => $status,
                    'message' => $message,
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

    public function sync(\App\Services\ChecklogSyncService $service): JsonResponse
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
}
