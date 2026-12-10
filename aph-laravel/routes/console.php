<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Requiere el cron del servidor: * * * * * php artisan schedule:run (ver docs/instalacion-vps.md).
Schedule::command('aph:purge-drafts')->dailyAt('03:15')->withoutOverlapping();
Schedule::command('aph:purge-retained')->dailyAt('03:30')->withoutOverlapping();
