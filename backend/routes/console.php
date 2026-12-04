<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Open-Meteo past-hour values are model estimates, not independent observations.
Schedule::command('weather:ingest')->hourlyAt(0)->withoutOverlapping();
Schedule::command('weather:forecast-range --from=1 --to=24 --algorithm=historical_average')->hourlyAt(10)->withoutOverlapping();
Schedule::command('weather:forecast-range --from=1 --to=24 --algorithm=similar_conditions')->hourlyAt(15)->withoutOverlapping();
// Finalize the previous UTC calendar day.
Schedule::command('weather:aggregate')->dailyAt('00:05')->timezone('UTC')->withoutOverlapping();
Schedule::command('weather:import-archive --days=14')->dailyAt('02:00')->timezone('UTC')->withoutOverlapping()->runInBackground();
Schedule::command('weather:validate')
    ->hourlyAt(35)
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/weather-validation.log'));
