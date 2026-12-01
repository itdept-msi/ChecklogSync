<?php

namespace App\Console\Commands;

use App\Models\SyncRun;
use App\Services\ChecklogSyncService;
use Illuminate\Console\Command;
use Throwable;

class RunChecklogSync extends Command
{
    protected $signature = 'checklog:sync';

    protected $description = 'Menjalankan sinkronisasi checklog WDMS ke SecurityApp';

    public function handle(ChecklogSyncService $service): int
    {
        $run = SyncRun::query()->create([
            'started_at' => now(),
            'status' => 'running',
            'message' => 'Sinkronisasi dimulai.',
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

            $this->info($result['message'] ?? 'Sinkronisasi berhasil.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $run->update([
                'finished_at' => now(),
                'status' => 'failed',
                'message' => $exception->getMessage(),
            ]);

            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
