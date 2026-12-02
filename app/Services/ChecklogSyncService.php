<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ChecklogSyncService
{
    public function run(): array
    {
        foreach ([
            'checklog.wdms_host',
            'checklog.wdms_database',
            'checklog.wdms_username',
            'checklog.wdms_password',
            'checklog.securityapp_api_base_url',
            'checklog.securityapp_api_username',
            'checklog.securityapp_api_password',
        ] as $key) {
            if (blank(config($key))) {
                throw new RuntimeException("Konfigurasi belum lengkap: {$key}");
            }
        }

        $table = $this->identifier((string) config('checklog.wdms_table'));
        $employeeColumn = $this->identifier((string) config('checklog.wdms_employee_code_column'));
        $timeColumn = $this->identifier((string) config('checklog.wdms_punch_time_column'));
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $todayStart = Carbon::now($timezone)->startOfDay();
        $tomorrowStart = $todayStart->copy()->addDay();

        try {
            $sourceRows = DB::connection('wdms')
                ->table($table)
                ->whereNotNull($employeeColumn)
                ->whereNotNull($timeColumn)
                ->where($timeColumn, '>=', $todayStart)
                ->where($timeColumn, '<', $tomorrowStart)
                ->orderBy($timeColumn)
                ->get([$employeeColumn, $timeColumn]);
        } catch (Throwable $exception) {
            throw new RuntimeException(
                'Gagal membaca transaksi WDMS hari ini. Periksa WDMS_TABLE, WDMS_EMPLOYEE_CODE_COLUMN, dan WDMS_PUNCH_TIME_COLUMN. Detail: ' . $exception->getMessage(),
                previous: $exception
            );
        }

        $grouped = [];
        foreach ($sourceRows as $source) {
            $employeeCode = trim((string) $source->{$employeeColumn});
            if ($employeeCode === '') {
                continue;
            }

            $punch = Carbon::parse($source->{$timeColumn})->setTimezone($timezone);
            $date = $punch->format('Y-m-d');
            $key = strtolower($employeeCode) . '|' . $date;

            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'employeeCode' => $employeeCode,
                    'attendanceDate' => $date,
                    'first' => $punch,
                    'last' => $punch,
                ];
                continue;
            }

            if ($punch->lt($grouped[$key]['first'])) {
                $grouped[$key]['first'] = $punch;
            }
            if ($punch->gt($grouped[$key]['last'])) {
                $grouped[$key]['last'] = $punch;
            }
        }

        // Endpoint SecurityApp menerima memberCode, attendanceDate, dan checkInTime.
        // Check-out tidak dikirim karena endpoint tersebut belum memproses checkOutTime.
        $records = [];
        foreach ($grouped as $item) {
            $records[] = [
                'memberCode' => $item['employeeCode'],
                'attendanceDate' => $item['attendanceDate'],
                'checkInTime' => $item['first']->format('H:i:s'),
            ];
        }

        $found = count($records);
        if ($found === 0) {
            return [
                'found' => 0,
                'sent' => 0,
                'failed' => 0,
                'message' => 'Tidak ada data checklog WDMS untuk tanggal ' . $todayStart->toDateString() . '.',
            ];
        }

        $baseUrl = rtrim((string) config('checklog.securityapp_api_base_url'), '/');
        $token = $this->login($baseUrl);
        $batchSize = max(1, min(1000, (int) config('checklog.batch_size', 500)));
        $sent = 0;
        $failed = 0;
        $messages = [];

        foreach (array_chunk($records, $batchSize) as $batch) {
            $response = Http::acceptJson()
                ->asJson()
                ->withToken($token)
                ->connectTimeout(10)
                ->timeout(60)
                ->post($baseUrl . config('checklog.securityapp_api_sync_endpoint'), ['records' => $batch]);

            // Token mungkin telah diganti oleh login lain; login ulang dan retry batch ini sekali.
            if ($response->status() === 401) {
                $token = $this->login($baseUrl);
                $response = Http::acceptJson()
                    ->asJson()
                    ->withToken($token)
                    ->connectTimeout(10)
                    ->timeout(60)
                    ->post($baseUrl . config('checklog.securityapp_api_sync_endpoint'), ['records' => $batch]);
            }

            if (! $response->successful() && $response->status() !== 207) {
                throw new RuntimeException(
                    'API SecurityApp menolak batch checklog (HTTP ' . $response->status() . '): '
                    . Str::limit((string) $response->body(), 1000)
                );
            }

            $data = $response->json('data', []);
            $inserted = (int) ($data['totalInserted'] ?? 0);
            $duplicate = (int) ($data['totalDuplicate'] ?? 0);
            $ignored = (int) ($data['totalIgnoredNotScheduled'] ?? 0);
            $sent += $inserted;
            $failed += $ignored;
            $messages[] = sprintf(
                'Batch %d: %d masuk, %d duplikat, %d diabaikan karena tidak terjadwal.',
                count($messages) + 1,
                $inserted,
                $duplicate,
                $ignored
            );
        }

        return [
            'found' => $found,
            'sent' => $sent,
            'failed' => $failed,
            'message' => implode(' ', $messages),
        ];
    }

    private function login(string $baseUrl): string
    {
        $response = Http::acceptJson()
            ->asJson()
            ->connectTimeout(10)
            ->timeout(15)
            ->post($baseUrl . config('checklog.securityapp_api_login_endpoint'), [
                'username' => config('checklog.securityapp_api_username'),
                'password' => config('checklog.securityapp_api_password'),
            ]);

        $token = $response->json('token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            $status = $response->status();
            $message = in_array($status, [401, 403], true)
                ? 'Login akun integrasi SecurityApp ditolak. Pastikan akun aktif dan requiresDeviceCertificate=false.'
                : 'Login ke SecurityApp gagal (HTTP ' . $status . ').';
            throw new RuntimeException($message);
        }

        return $token;
    }

    private function identifier(string $value): string
    {
        if ($value === '' || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\.[A-Za-z_][A-Za-z0-9_]*)?$/', $value)) {
            throw new RuntimeException('Nama tabel atau kolom WDMS tidak valid: ' . $value);
        }

        return $value;
    }
}
