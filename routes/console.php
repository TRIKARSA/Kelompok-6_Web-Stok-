<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Backup database harian (butuh scheduler: php artisan schedule:work atau cron schedule:run).
Schedule::command('db:backup')->dailyAt('02:00');
