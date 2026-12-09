<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Data retention. Needs the Laravel scheduler (cron) to be running.
\Illuminate\Support\Facades\Schedule::command('aet:purge-passports')->monthly();
