<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ForecastController extends Controller
{
    public function index(Request $request, int $cityId)
    {
        $validated = $request->validate(['algorithm' => 'sometimes|in:historical_average,similar_conditions',]);

        $algorithm = $validated['algorithm'] ?? 'historical_average';

        $city = DB::table('cities')->where('id', $cityId)->first();

        if (!$city) return response()->json(['message' => 'City not found',], 404);

        $now = now('UTC');

        $predictions = DB::table('weather_predictions')
            ->where('city_id', $cityId)
            ->where('algorithm_type', $algorithm)
            ->where('algorithm_version', 2)
            ->where('generated_at', '<=', $now)
            ->where('predicted_for_at', '>=', $now)
            ->where('predicted_for_at', '<=', $now->copy()->addHours(24))
            ->orderByDesc('generated_at')
            ->orderByDesc('id')
            ->get()
            ->unique('predicted_for_at')
            ->sortBy('predicted_for_at')
            ->values();

        return response()->json([
            'data' => [
                'city_id' => $cityId,
                'algorithm' => $algorithm,
                'algorithm_version' => 2,
                'forecast' => $predictions->map(function ($item) {
                    return [
                        'predicted_for_at' => $item->predicted_for_at,
                        'generated_at' => $item->generated_at,
                        'temperature' => (float) $item->predicted_temp,
                        'precipitation' => (float) $item->predicted_precipitation,
                        'confidence_score' => $item->confidence_score === null ? null : (float) $item->confidence_score,
                    ];
                })->values(),
            ],
        ]);
    }
}
