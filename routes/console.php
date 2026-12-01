<?php

use Illuminate\\Support\\Facades\\Schedule;

// Keep database access out of application bootstrap and Composer package discovery.
// The command reads the latest schedule settings each minute at runtime.
Schedule::command('checklog:dispatch-due')
    ->everyMinute()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();
