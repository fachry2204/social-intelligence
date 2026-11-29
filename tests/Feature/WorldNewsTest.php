<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WorldNewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_world_and_country_feeds_are_separate_cached_and_not_saved(): void
    {
        $item = '<item><title>News</title><link>https://news.google.com/rss/articles/example</link></item>';
        Http::fake(['https://news.google.com/*' => Http::response('<rss><channel>'.$item.$item.'</channel></rss>')]);
        $this->getJson('/api/discovery/world-news')->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/discovery/world-news')->assertOk()->assertJsonPath('edition', 'WORLD')->assertJsonCount(1, 'items');
        $this->getJson('/api/discovery/world-news?edition=ID')->assertOk()->assertJsonPath('edition', 'ID');
        $this->getJson('/api/discovery/world-news?edition=ID')->assertOk();
        $this->getJson('/api/discovery/world-news?edition=XX')->assertUnprocessable();
        Http::assertSent(fn ($request) => str_contains($request->url(), '/topic/WORLD?'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/rss?') && str_contains($request->url(), 'gl=ID'));
        Http::assertSentCount(2);
        $this->assertDatabaseCount('news_articles', 0);
    }

    public function test_search_counts_only_unique_articles_within_inclusive_utc_dates(): void
    {
        $item = fn ($id, $date) => "<item><title>Climate</title><link>https://news.google.com/rss/articles/$id</link><pubDate>$date</pubDate></item>";
        $inside = $item('inside', '2026-11-25T23:59:59Z');
        Http::fake(['https://news.google.com/*' => Http::response('<rss><channel>'.$inside.$inside.$item('outside', '2026-11-26T00:00:00Z').$item('unknown', '').'</channel></rss>')]);
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/discovery/world-news?edition=ID&q=Climate&from=2026-11-25&to=2026-11-25')
            ->assertOk()->assertJsonPath('total', 1)->assertJsonCount(1, 'items');
        Http::assertSent(fn ($request) => str_contains($request->url(), '/rss/search?') && str_contains(urldecode($request->url()), 'Climate after:2026-11-24 before:2026-11-26'));
        $this->getJson('/api/discovery/world-news?from=2026-11-26&to=2026-11-25')->assertUnprocessable();
    }

    public function test_provider_failure_keeps_edition_options_available(): void
    {
        Http::fake(['https://news.google.com/*' => Http::response('', 503)]);
        $this->actingAs(User::factory()->create())->getJson('/api/discovery/world-news?edition=JP')
            ->assertServiceUnavailable()->assertJsonPath('editions.JP', 'Jepang');
    }
}
