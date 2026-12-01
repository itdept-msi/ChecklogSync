<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

$settings = DB::table('sync_settings')->where('id', 1)->first();

if ($settings && $settings->enabled) {
    $times = json_decode($settings->run_times, true) ?: [];

    foreach ($times as $time) {
        Schedule::command('checklog:sync')
            ->dailyAt($time)
            ->timezone('Asia/Jakarta')
            ->withoutOverlapping();
    }
}
