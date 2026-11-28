<?php

namespace App\Services\Weather;

use Illuminate\Support\Facades\DB;

class PredictionAnalyticsService
{
    private function columns(array $filters): array
    {
        return ($filters['source'] ?? 'legacy') === 'model'
            ? ['model_actual_temp', 'model_error_margin']
            : ['actual_temp', 'error_margin'];
    }

    public function getAccuracy(array $filters = []): array
    {
        [$actual, $error] = $this->columns($filters);
        $metrics = "COUNT(*) as total_checked, AVG($error) as mae, SQRT(AVG($error * $error)) as rmse";
        $overall = $this->buildBaseQuery($filters)->selectRaw($metrics)->first();
        $byAlgorithm = $this->buildBaseQuery($filters)
            ->selectRaw("algorithm_type, $metrics")->groupBy('algorithm_type')->get()
            ->map(fn ($row) => ['algorithm' => $row->algorithm_type] + $this->metric($row))->values();
        $rows = $this->buildBaseQuery($filters)
            ->selectRaw("id, city_id, algorithm_type, algorithm_version, generated_at, predicted_for_at, predicted_temp, $actual as actual, $error as deviation")
            ->orderByDesc('predicted_for_at')->orderByDesc('generated_at')->limit(100)->get();

        return ['source' => $filters['source'] ?? 'legacy', 'overall' => $this->metric($overall),
            'by_algorithm' => $byAlgorithm, 'rows' => $rows];
    }

    public function compareAlgorithms(array $filters = []): array
    {
        [, $error] = $this->columns($filters);
        $stats = $this->buildBaseQuery($filters)
            ->selectRaw("algorithm_type, COUNT(*) as total_checked, AVG($error) as mae, SQRT(AVG($error * $error)) as rmse")
            ->groupBy('algorithm_type')->orderBy('mae')->get();
        return ['best_algorithm' => $stats->count() >= 2 ? $stats->first()->algorithm_type : null,
            'ranking' => $stats->map(fn ($row) => ['algorithm' => $row->algorithm_type] + $this->metric($row))->values()->toArray()];
    }

    private function metric(object $row): array
    {
        return ['total_checked' => (int) $row->total_checked,
            'mae' => $row->mae === null ? null : round((float) $row->mae, 3),
            'rmse' => $row->rmse === null ? null : round((float) $row->rmse, 3)];
    }

    private function buildBaseQuery(array $filters)
    {
        [$actual, $error] = $this->columns($filters);
        $source = $filters['source'] ?? 'legacy';
        return DB::table('weather_predictions')
            ->whereNotNull($actual)->whereNotNull($error)
            ->when($source === 'era5', fn ($q) => $q->where('actual_source', 'open_meteo_era5'))
            ->when($source === 'legacy', fn ($q) => $q->whereNull('actual_source'))
            ->when($filters['version'] ?? null, fn ($q, $v) => $q->where('algorithm_version', $v))
            ->when($filters['city_id'] ?? null, fn ($q, $v) => $q->where('city_id', $v))
            ->when($filters['algorithm'] ?? null, fn ($q, $v) => $q->where('algorithm_type', $v))
            ->when($filters['hours'] ?? null, fn ($q, $v) => $q->whereBetween('predicted_for_at', [now('UTC')->subHours((int) $v), now('UTC')]))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->where('predicted_for_at', '>=', $v . ' 00:00:00'))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->where('predicted_for_at', '<=', $v . ' 23:59:59'));
    }
}
