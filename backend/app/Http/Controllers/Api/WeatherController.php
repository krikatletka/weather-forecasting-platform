<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\WeatherLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class WeatherController extends Controller
{
    /**
     * Отримання актуальної погоди з Open-Meteo
     * без змішування з погодинним рядом.
     */
    public function current(int $cityId): JsonResponse
    {
        $city = City::where('is_active', true)->find($cityId);

        if (!$city) {
            return response()->json([
                'message' => 'Місто не знайдено',
            ], 404);
        }

        try {
            $response = Http::timeout(15)->get(
                'https://api.open-meteo.com/v1/forecast',
                [
                    'latitude' => $city->latitude,
                    'longitude' => $city->longitude,
                    'current' => implode(',', [
                        'temperature_2m',
                        'relative_humidity_2m',
                        'apparent_temperature',
                        'surface_pressure',
                        'wind_speed_10m',
                        'wind_direction_10m',
                        'precipitation',
                        'weather_code',
                    ]),
                    'timezone' => 'UTC',
                    'wind_speed_unit' => 'ms',
                ]
            );

            if (!$response->successful()) {
                return response()->json([
                    'message' => 'Не вдалося отримати погодні дані від Open-Meteo',
                ], 502);
            }

            $current = $response->json('current');

            if (!$current || !isset($current['temperature_2m'], $current['time'])) {
                return response()->json([
                    'message' => 'Open-Meteo не повернув погодні дані',
                ], 502);
            }

            // Current model snapshot is displayed, not inserted into the hourly series.
            $weather = [
                'recorded_at' => \Carbon\CarbonImmutable::parse($current['time'], 'UTC')->toIso8601String(),
                'temperature' => $current['temperature_2m'],
                'apparent_temperature' => $current['apparent_temperature'] ?? null,
                'surface_pressure' => $current['surface_pressure'] ?? null,
                'humidity' => $current['relative_humidity_2m'] ?? null,
                'wind_speed' => $current['wind_speed_10m'] ?? null,
                'wind_direction' => $current['wind_direction_10m'] ?? null,
                'precipitation' => $current['precipitation'] ?? null,
                'weather_code' => $current['weather_code'] ?? null,
                'data_source' => 'open_meteo_current',
            ];

            return response()->json([
                'city' => $city,
                'weather' => $weather,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Помилка під час отримання погодних даних',
            ], 500);
        }
    }

    /**
     * Отримання історії погоди міста.
     */
    public function history(Request $request, int $cityId): JsonResponse
    {
        $city = City::where('is_active', true)->find($cityId);

        if (!$city) {
            return response()->json([
                'message' => 'Місто не знайдено',
            ], 404);
        }

        $validated = $request->validate([
            'hours' => ['sometimes', 'integer', 'min:1', 'max:4320'],
        ]);

        $hours = $validated['hours'] ?? 24;

        $latestRecord = WeatherLog::where('city_id', $cityId)
            ->where('data_source', 'open_meteo_model')
            ->latest('recorded_at')
            ->first();

        if (!$latestRecord) {
            return response()->json([
                'message' => 'Історія погоди відсутня',
            ], 404);
        }

        $from = $latestRecord->recorded_at->copy()->subHours($hours - 1);

        $weather = WeatherLog::where('city_id', $cityId)
            ->where('data_source', 'open_meteo_model')
            ->whereBetween('recorded_at', [
                $from,
                $latestRecord->recorded_at,
            ])
            ->orderBy('recorded_at')
            ->get();

        return response()->json([
            'city' => $city->name,
            'hours' => $hours,
            'count' => $weather->count(),
            'data' => $weather,
        ]);
    }
}
