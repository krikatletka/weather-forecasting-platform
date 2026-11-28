<?php

namespace App\Listeners;

use App\Events\WeatherLogCreated;
use App\Jobs\SendWeatherAlertJob;
use App\Models\NotificationLog;
use App\Models\WeatherLog;
use App\Services\Alerts\AlertEvaluationService;

class EvaluateWeatherAlerts
{
    public function __construct(private AlertEvaluationService $service) {}

    public function handle(WeatherLogCreated $event): void
    {
        $current = $event->weatherLog;

        // Database defaults are not necessarily hydrated after Eloquent create().
        // Read the persisted row before comparing records from the same source.
        if ($current->data_source === null) {
            $current = $current->fresh();
            if ($current === null || $current->data_source === null) {
                return;
            }
        }

        $previous = WeatherLog::where('city_id', $current->city_id)
            ->where('data_source', $current->data_source)
            ->where('recorded_at', '<', $current->recorded_at)
            ->orderByDesc('recorded_at')
            ->first();

        foreach ($this->service->evaluate($current, $previous) as $rule) {
            $column = AlertEvaluationService::PARAMETERS[$rule->parameter];

            $log = NotificationLog::firstOrCreate([
                'alert_rule_id' => $rule->id,
                'weather_log_id' => $current->id,
            ], [
                'user_id' => $rule->user_id,
                'triggered_value' => $current->{$column},
                'status' => 'pending',
            ]);

            if ($log->wasRecentlyCreated) {
                SendWeatherAlertJob::dispatch($log->id);
            }
        }
    }
}
