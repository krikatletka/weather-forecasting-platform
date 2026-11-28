<?php

namespace App\Services\Weather;

use Illuminate\Support\Facades\DB;

class BacktestingService
{
    public function __construct(
        private readonly ForecastAlgorithms $algorithms
    ) {
    }

    /**
     * Порівняння алгоритмів на архівних погодних даних.
     *
     * Використовуються лише записи до моменту прогнозування.
     * Результат перевіряється за архівним значенням у майбутньому.
     */
    public function run(?int $cityId = null, int $strideHours = 6): array
    {
        if ($strideHours < 1 || $strideHours > 24) {
            throw new \InvalidArgumentException(
                'Stride must be between 1 and 24 hours.'
            );
        }

        $cityQuery = DB::table('cities')
            ->whereIn('id', function ($query) {
                $query->select('city_id')
                    ->from('weather_archive_logs')
                    ->where('data_source', 'open_meteo_era5')
                    ->distinct();
            });

        if ($cityId !== null) {
            $cityQuery->where('id', $cityId);
        }

        $cities = $cityQuery->orderBy('id')->get();

        $horizons = [1, 6, 12, 24];

        $metrics = [];

        foreach (['historical_average', 'similar_conditions'] as $algorithm) {
            foreach ($horizons as $horizon) {
                $metrics[$algorithm][$horizon] = [
                    'count' => 0,
                    'absolute_error_sum' => 0.0,
                    'squared_error_sum' => 0.0,
                ];
            }
        }

        $testedCities = 0;

        foreach ($cities as $city) {
            $archive = DB::table('weather_archive_logs')
                ->where('city_id', $city->id)
                ->where('data_source', 'open_meteo_era5')
                ->orderBy('recorded_at')
                ->get();

            if ($archive->count() < 200) {
                continue;
            }

            // Normalize timestamps and features once, rather than parsing
            // the entire archive for every forecast and horizon.
            $map = [];
            foreach ($archive as $row) {
                $timestamp = (new \DateTimeImmutable(
                    $row->recorded_at, new \DateTimeZone('UTC')
                ))->getTimestamp();
                $map[$timestamp] = $this->features($row);
            }
            ksort($map, SORT_NUMERIC);
            $times = array_keys($map);
            $firstAt = $times[0];
            $lastAt = $times[count($times) - 1];
            $firstIssueAt = intdiv($firstAt + 7 * 86400, 3600) * 3600;
            $lastIssueAt = $lastAt - 24 * 3600;
            $cityTested = false;

            for ($issuedAt = $firstIssueAt; $issuedAt <= $lastIssueAt;
                $issuedAt += $strideHours * 3600) {
                $current = $map[$issuedAt] ?? null;
                if ($current === null) {
                    continue;
                }

                // Match only previously available candidate states. The same
                // candidate list is reusable across all four horizons.
                $eligible = [];
                foreach ($times as $when) {
                    if ($when >= $issuedAt) {
                        break;
                    }
                    $past = $map[$when];
                    if (abs($current['surface_pressure'] - $past['surface_pressure']) <= 3 &&
                        abs($current['humidity'] - $past['humidity']) <= 5) {
                        $eligible[] = $when;
                    }
                }

                foreach ($horizons as $horizon) {
                    $offset = $horizon * 3600;
                    $targetAt = $issuedAt + $offset;
                    $actual = $map[$targetAt] ?? null;
                    if ($actual === null) {
                        continue;
                    }

                    // Same UTC hour, last 14 days, chronological order.
                    $samples = [];
                    for ($when = $targetAt - 15 * 86400; $when < $issuedAt; $when += 86400) {
                        if ($when < $issuedAt - 14 * 86400 || !isset($map[$when])) {
                            continue;
                        }
                        $samples[] = [
                            'day' => $when / 86400,
                            'temperature' => $map[$when]['temperature'],
                            'precipitation' => $map[$when]['precipitation'],
                        ];
                    }
                    $averageResult = $this->algorithms->historicalAverage($samples, $targetAt / 86400);
                    if ($averageResult !== null) {
                        $this->addResult($metrics['historical_average'][$horizon],
                            $averageResult['temperature'], $actual['temperature']);
                        $cityTested = true;
                    }

                    // The outcome of each analog must also precede issuance.
                    $pairs = [];
                    foreach ($eligible as $when) {
                        $futureAt = $when + $offset;
                        if ($futureAt >= $issuedAt) {
                            break;
                        }
                        if (!isset($map[$futureAt])) {
                            continue;
                        }
                        $pairs[] = ['current' => $map[$when], 'future' => $map[$futureAt]];
                    }
                    $similarResult = $this->algorithms->similarConditions($current, $pairs);
                    if ($similarResult !== null) {
                        $this->addResult($metrics['similar_conditions'][$horizon],
                            $similarResult['temperature'], $actual['temperature']);
                        $cityTested = true;
                    }
                }
            }

            if ($cityTested) {
                $testedCities++;
            }
        }

        $results = [];

        foreach ($metrics as $algorithm => $horizonMetrics) {
            foreach ($horizonMetrics as $horizon => $metric) {
                $count = $metric['count'];

                $results[] = [
                    'algorithm' => $algorithm,
                    'horizon_hours' => $horizon,
                    'count' => $count,
                    'mae' => $count > 0
                        ? round(
                            $metric['absolute_error_sum'] / $count,
                            3
                        )
                        : null,
                    'rmse' => $count > 0
                        ? round(
                            sqrt(
                                $metric['squared_error_sum'] / $count
                            ),
                            3
                        )
                        : null,
                ];
            }
        }

        return [
            'tested_cities' => $testedCities,
            'stride_hours' => $strideHours,
            'algorithm_version' => 2,
            'results' => $results,
        ];
    }

    private function addResult(
        array &$metric,
        float $predicted,
        float $actual
    ): void {
        $error = abs($actual - $predicted);

        $metric['count']++;
        $metric['absolute_error_sum'] += $error;
        $metric['squared_error_sum'] += $error ** 2;
    }

    private function features(object $row): array
    {
        return [
            'temperature' => (float) $row->temperature,
            'surface_pressure' => (float) $row->surface_pressure,
            'humidity' => (float) $row->humidity,
            'wind_speed' => (float) $row->wind_speed,
            'wind_direction' => (float) $row->wind_direction,
            'precipitation' => (float) $row->precipitation,
        ];
    }
}
