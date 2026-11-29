<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class WorldEarthquakeController extends Controller
{
    public function __invoke()
    {
        try {
            return Cache::remember('matadunia:usgs:m25-week:v1', 300, function () {
                $response = Http::acceptJson()->connectTimeout(4)->timeout(10)->withoutRedirecting()
                    ->get('https://earthquake.usgs.gov/earthquakes/feed/v1.0/summary/2.5_week.geojson');
                if (! $response->successful() || strlen($response->body()) > 4 * 1024 * 1024 || ! is_array($features = $response->json('features'))) {
                    throw new RuntimeException('Invalid USGS feed');
                }

                $items = [];
                foreach ($features as $feature) {
                    $coords = data_get($feature, 'geometry.coordinates');
                    $mag = data_get($feature, 'properties.mag');
                    $time = data_get($feature, 'properties.time');
                    if (! is_array($coords) || ! is_numeric($coords[0] ?? null) || ! is_numeric($coords[1] ?? null)
                        || abs($coords[0]) > 180 || abs($coords[1]) > 90 || ! is_numeric($mag) || ! is_numeric($time)) {
                        continue;
                    }
                    $place = data_get($feature, 'properties.place');
                    $items[] = ['lat' => (float) $coords[1], 'lon' => (float) $coords[0], 'magnitude' => (float) $mag,
                        'depth_km' => is_numeric($coords[2] ?? null) ? (float) $coords[2] : null, 'time_ms' => (int) $time,
                        'place' => is_string($place) ? mb_substr($place, 0, 250) : 'Lokasi tidak tersedia'];
                }

                return ['source' => 'USGS', 'items' => $items, 'fetched_at' => now()->toIso8601String()];
            });
        } catch (ConnectionException|RuntimeException $e) {
            return response()->json(['message' => 'Feed gempa USGS sedang tidak tersedia.'], 503);
        }
    }
}
