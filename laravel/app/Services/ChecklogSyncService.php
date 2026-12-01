<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Tempat integrasi proses WDMS -> SecurityApp.
 *
 * Jangan menebak endpoint/payload. Porting aturan dari
 * SecurityApp_CheckLog_Sync.py setelah file tersebut diperiksa.
 */
class ChecklogSyncService
{
    public function run(): array
    {
        $required = [
            'checklog.wdms_host',
            'checklog.wdms_database',
            'checklog.wdms_username',
            'checklog.wdms_password',
            'checklog.securityapp_api_base_url',
            'checklog.securityapp_api_token',
        ];

        foreach ($required as $key) {
            if (blank(config($key))) {
                throw new RuntimeException("Konfigurasi belum lengkap: {$key}");
            }
        }

        throw new RuntimeException(
            'Mesin sinkronisasi belum diintegrasikan. Tidak ada data yang dikirim.'
        );
    }
}
