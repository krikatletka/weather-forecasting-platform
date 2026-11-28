<?php

namespace Tests\Feature;

use App\Models\City;
use App\Services\Weather\PredictionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PredictionArchiveHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function observation(string $table, string $source, int $cityId, CarbonImmutable $at, float $temperature, float $pressure = 1000): void
    {
        DB::table($table)->insert([
            'city_id' => $cityId,
            'data_source' => $source,
            'recorded_at' => $at->format('Y-m-d H:i:s'),
            'temperature' => $temperature,
            'surface_pressure' => $pressure,
            'humidity' => 70,
            'wind_speed' => 3,
            'wind_direction' => 180,
            'precipitation' => 0,
            'weather_code' => 3,
        ]);
    }

    public function test_knn_uses_archive_without_future_data_or_duplicate_pairs(): void
    {
        $issue = CarbonImmutable::parse('2026-11-28 12:00:00', 'UTC');
        CarbonImmutable::setTestNow($issue);
        try {
            $city = City::forceCreate([
                'name' => 'Archive test city', 'latitude' => 50.45,
                'longitude' => 30.52, 'timezone' => 'Europe/Kyiv', 'is_active' => true,
            ]);
            $id = (int) $city->id;
            $this->observation('weather_logs', 'open_meteo_model', $id, $issue->subHour(), 10);

            // Three complete 24-hour analogs, all beyond the former 90-day history.
            foreach ([150, 130, 110] as $days) {
                $past = $issue->subDays($days);
                $this->observation('weather_archive_logs', 'open_meteo_era5', $id, $past, 10);
                $this->observation('weather_archive_logs', 'open_meteo_era5', $id, $past->addDay(), 12);
            }

            // A duplicate complete pair from the live source must be counted only once.
            $past = $issue->subDays(150);
            $this->observation('weather_logs', 'open_meteo_model', $id, $past, 10);
            $this->observation('weather_logs', 'open_meteo_model', $id, $past->addDay(), 12);

            // Reject pressure outside ±3 hPa.
            $past = $issue->subDays(100);
            $this->observation('weather_archive_logs', 'open_meteo_era5', $id, $past, 10, 1004);
            $this->observation('weather_archive_logs', 'open_meteo_era5', $id, $past->addDay(), 80);

            // Reject a pair whose target falls exactly at issuance.
            $this->observation('weather_archive_logs', 'open_meteo_era5', $id, $issue->subDay(), 10);
            $this->observation('weather_archive_logs', 'open_meteo_era5', $id, $issue, 80);

            // Do not join two different sources into a single historical pair.
            $past = $issue->subDays(90);
            $this->observation('weather_archive_logs', 'open_meteo_era5', $id, $past, 10);
            $this->observation('weather_logs', 'open_meteo_model', $id, $past->addDay(), 80);

            // Ignore synthetic history.
            $past = $issue->subDays(80);
            $this->observation('weather_logs', 'synthetic', $id, $past, 10);
            $this->observation('weather_logs', 'synthetic', $id, $past->addDay(), 80);

            $service = app(PredictionService::class);
            $result = $service->predict($id, $issue, 24, 'similar_conditions');
            $this->assertSame(12.0, $result['temperature']);
            $this->assertSame(3, $result['samples']);
            $this->assertDatabaseHas('weather_predictions', [
                'id' => $result['id'], 'algorithm_version' => 2,
                'predicted_temp' => 12, 'predicted_for_at' => '2026-11-29 12:00:00',
            ]);
            $repeat = $service->predict($id, $issue, 24, 'similar_conditions');
            $this->assertSame($result['id'], $repeat['id']);
            $this->assertSame(12.0, $repeat['temperature']);
            $this->assertSame(1, DB::table('weather_predictions')->where('city_id', $id)->count());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
