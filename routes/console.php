<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

// The scheduler may start before the web container has completed migrations.
if (Schema::hasTable('sync_settings')) {
    $settings = DB::table('sync_settings')->where('id', 1)->first();

    if ($settings && $settings->enabled) {
        $schedules = json_decode($settings->run_times, true) ?: [];

        foreach ($schedules as $item) {
            // Backward compatibility with older rows that stored plain time strings.
            $time = is_array($item) ? ($item['time'] ?? null) : $item;

            if (is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                Schedule::command('checklog:sync')
                    ->dailyAt($time)
                    ->timezone('Asia/Jakarta')
                    ->withoutOverlapping();
            }
        }
    }
}
