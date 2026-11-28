<?php

namespace App\Services\Weather;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class PredictionService
{
    /**
     * Джерело погодинних даних для реального прогнозування.
     * Поточний стан береться лише з оперативної моделі Open-Meteo.
     * ERA5 використовується окремо як історія для kNN; synthetic виключено.
     */
    private const DATA_SOURCE = 'open_meteo_model';
    private const ARCHIVE_SOURCE = 'open_meteo_era5';
    // 180 archived days plus the six-day publication buffer.
    private const ANALOG_LOOKBACK_DAYS = 371;

    public function __construct(
        private readonly ForecastAlgorithms $algorithms
    ) {
    }

    /**
     * Створює прогноз на майбутню годину,
     * використовуючи лише дані, доступні на момент прогнозування.
     */
    public function predict(
        int $cityId,
        CarbonImmutable $issuedAt,
        int $horizonHours = 1,
        string $algorithm = 'historical_average'
    ): array {
        if ($horizonHours < 1 || $horizonHours > 24) {
            throw new \InvalidArgumentException(
                'Forecast horizon must be 1–24 hours.'
            );
        }

        if (
            !in_array(
                $algorithm,
                ['historical_average', 'similar_conditions'],
                true
            )
        ) {
            throw new \InvalidArgumentException(
                'Invalid forecast algorithm.'
            );
        }

        $issuedAt = $issuedAt->utc()->startOfHour();
        if (!$issuedAt->equalTo(CarbonImmutable::now('UTC')->startOfHour())) {
            throw new \InvalidArgumentException('Live forecasts must be issued in the current UTC hour; use weather:backtest for historical experiments.');
        }
        $target = $issuedAt->addHours($horizonHours);

        // Беремо лише модельні погодинні дані,
        // які були доступні до моменту прогнозування.
        $rows = DB::table('weather_logs')
            ->where('city_id', $cityId)
            ->where('data_source', self::DATA_SOURCE)
            ->where(
                'recorded_at',
                '<=',
                $issuedAt->format('Y-m-d H:i:s')
            )
            ->where(
                'recorded_at',
                '>=',
                $issuedAt->subDays(90)->format('Y-m-d H:i:s')
            )
            ->orderBy('recorded_at')
            ->get();

        if ($rows->isEmpty()) {
            throw new \RuntimeException(
                'No Open-Meteo model history for this city.'
            );
        }

        $currentRow = $rows->last();

        $currentAt = CarbonImmutable::parse(
            $currentRow->recorded_at,
            'UTC'
        );

        // Не будуємо прогноз на основі застарілих даних.
        if ($currentAt->diffInHours($issuedAt, false) > 3) {
            throw new \RuntimeException(
                'Latest Open-Meteo model data is stale. Run weather:ingest first.'
            );
        }

        $current = $this->features($currentRow);

        if ($algorithm === 'historical_average') {
            $samples = [];

            foreach ($rows as $row) {
                $when = CarbonImmutable::parse(
                    $row->recorded_at,
                    'UTC'
                );

                // Беремо попередні значення для тієї самої години доби.
                if (
                    $when->hour === $target->hour &&
                    $when->lessThan($issuedAt) &&
                    $when->greaterThanOrEqualTo($issuedAt->subDays(14))
                ) {
                    $samples[] = [
                        'day' => $when->getTimestamp() / 86400,
                        'temperature' => (float) $row->temperature,
                        'precipitation' => (float) $row->precipitation,
                    ];
                }
            }


            $result = $this->algorithms->historicalAverage(
                $samples, $target->getTimestamp() / 86400
            );
        } else {
            // Build complete pairs independently in each source. Never join
            // a model estimate to an ERA5 value or use a future observation.
            $pairs = $this->analogPairs(
                'weather_logs', self::DATA_SOURCE,
                $cityId, $issuedAt, $horizonHours, $current
            );
            $archivePairs = $this->analogPairs(
                'weather_archive_logs', self::ARCHIVE_SOURCE,
                $cityId, $issuedAt, $horizonHours, $current
            );

            // Avoid double-counting overlapping timestamps. Prefer a complete
            // operational-model pair over an archive pair for the same hour.
            $pairs = array_values($pairs + $archivePairs);

            $result = $this->algorithms->similarConditions(
                $current,
                $pairs
            );
        }

        if ($result === null) {
            throw new \RuntimeException(
                'Insufficient eligible historical data for this prediction method (model / ERA5).'
            );
        }

        $data = [
            'city_id' => $cityId,
            'generated_at' => $issuedAt->format('Y-m-d H:i:s'),
            'predicted_for_at' => $target->format('Y-m-d H:i:s'),
            'predicted_temp' => $result['temperature'],
            'predicted_precipitation' => $result['precipitation'],
            'algorithm_type' => $algorithm,
            'algorithm_version' => 2,
            'confidence_score' => $result['confidence'],
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $identity = [
            'city_id' => $cityId,
            'generated_at' => $data['generated_at'],
            'predicted_for_at' => $data['predicted_for_at'],
            'algorithm_type' => $algorithm,
            'algorithm_version' => 2,
        ];

        $stored = DB::transaction(function () use ($identity, $data): array {
            $lockKey = implode(':', array_values($identity));

            DB::select(
                'SELECT pg_advisory_xact_lock(hashtext(?))',
                [$lockKey]
            );

            $existing = DB::table('weather_predictions')
                ->where($identity)
                ->orderBy('id')
                ->first();

            if ($existing === null) {
                return [
                    'id' => (int) DB::table('weather_predictions')->insertGetId($data),
                    'existing' => null,
                ];
            }

            // Preserve the original issued prediction and its validation.
            // Re-running the same issue/target/version must not rewrite history.
            return ['id' => (int) $existing->id, 'existing' => $existing];
        });

        if ($stored['existing'] !== null) {
            $existing = $stored['existing'];
            $result = [
                'temperature' => (float) $existing->predicted_temp,
                'precipitation' => (float) $existing->predicted_precipitation,
                'confidence' => (float) $existing->confidence_score,
                'samples' => null, // Original sample count is not persisted.
            ];
        }

        return [
            'id' => $stored['id'],
            'city_id' => $cityId,
            'issued_at' => $data['generated_at'],
            'target' => $data['predicted_for_at'],
            'algorithm' => $algorithm,
        ] + $result;
    }

    /**
     * Find historical analogs with an exact same-source target hour.
     * Both observations must precede the issue time. Pressure and humidity
     * tolerances are also enforced by ForecastAlgorithms as a safeguard.
     */
    private function analogPairs(
        string $table,
        string $source,
        int $cityId,
        CarbonImmutable $issuedAt,
        int $horizonHours,
        array $current
    ): array {
        $cutoff = $issuedAt->format('Y-m-d H:i:s');
        $start = $issuedAt->subDays(self::ANALOG_LOOKBACK_DAYS)
            ->format('Y-m-d H:i:s');

        $rows = DB::table($table . ' as past')
            ->join($table . ' as future', function ($join) use ($horizonHours) {
                $join->on('future.city_id', '=', 'past.city_id')
                    ->whereRaw(
                        "future.recorded_at = past.recorded_at + CAST(? AS integer) * INTERVAL '1 hour'",
                        [$horizonHours]
                    );
            })
            ->where('past.city_id', $cityId)
            ->where('past.data_source', $source)
            ->where('future.data_source', $source)
            ->where('past.recorded_at', '>=', $start)
            ->where('past.recorded_at', '<', $cutoff)
            ->where('future.recorded_at', '<', $cutoff)
            ->whereBetween('past.surface_pressure', [
                $current['surface_pressure'] - 3,
                $current['surface_pressure'] + 3,
            ])
            ->whereBetween('past.humidity', [
                $current['humidity'] - 5,
                $current['humidity'] + 5,
            ])
            ->select([
                'past.*',
                'future.temperature as future_temperature',
                'future.precipitation as future_precipitation',
            ])
            ->orderBy('past.recorded_at')
            ->get();

        $pairs = [];
        foreach ($rows as $row) {
            $key = CarbonImmutable::parse($row->recorded_at, 'UTC')
                ->format('Y-m-d H:i:s');
            $pairs[$key] = [
                'current' => $this->features($row),
                'future' => [
                    'temperature' => (float) $row->future_temperature,
                    'precipitation' => (float) $row->future_precipitation,
                ],
            ];
        }

        return $pairs;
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
