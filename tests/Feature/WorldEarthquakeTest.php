<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WorldEarthquakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_global_feed_normalizes_coordinates_and_caches_results(): void
    {
        Http::fake(['https://earthquake.usgs.gov/*' => Http::response(['features' => [
            ['geometry' => ['coordinates' => [120, -7, 12]], 'properties' => ['mag' => 4.2, 'time' => 1700000000000, 'place' => 'Example']],
            ['geometry' => ['coordinates' => [200, 0]]],
        ]])]);
        $url = '/api/discovery/world-earthquakes';
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url)->assertOk()->assertJsonPath('source', 'USGS')
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.lat', -7)->assertJsonPath('items.0.lon', 120);
        $this->getJson($url)->assertOk();
        Http::assertSentCount(1);
    }

    public function test_provider_failure_is_reported(): void
    {
        Http::fake(['https://earthquake.usgs.gov/*' => Http::response('', 503)]);
        $this->actingAs(User::factory()->create())->getJson('/api/discovery/world-earthquakes')->assertServiceUnavailable();
    }
}
