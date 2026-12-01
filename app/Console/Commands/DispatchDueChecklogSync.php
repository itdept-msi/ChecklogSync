<?php

namespace App\\Console\\Commands;

use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\Artisan;
use Illuminate\\Support\\Facades\\DB;
use Throwable;

class DispatchDueChecklogSync extends Command
{
    protected $signature = 'checklog:dispatch-due';

    protected $description = 'Memeriksa apakah ada jadwal sinkronisasi checklog yang harus dijalankan';

    public function handle(): int
    {
        try {
            $settings = DB::table('sync_settings')->where('id', 1)->first();

            if (! $settings || ! $settings->enabled) {
                return self::SUCCESS;
            }

            $schedules = json_decode($settings->run_times, true) ?: [];
            $currentTime = now('Asia/Jakarta')->format('H:i');

            foreach ($schedules as $item) {
                $scheduledTime = is_array($item) ? ($item['time'] ?? null) : $item;

                if ($scheduledTime === $currentTime) {
                    $this->info("Menjalankan sinkronisasi terjadwal pada {$currentTime} WIB.");

                    return Artisan::call('checklog:sync') === self::SUCCESS
                        ? self::SUCCESS
                        : self::FAILURE;
                }
            }

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Gagal memeriksa jadwal sinkronisasi: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}
