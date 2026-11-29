<?php

namespace Tests\Feature;

use App\Jobs\CollectNewsRange;
use App\Models\NewsCollection;
use App\Models\User;
use App\Services\OnlineNews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NewsRangeTest extends TestCase
{
    use RefreshDatabase;

    private function items(string $day, int $count): string
    {
        $xml = '';
        for ($i = 0; $i < $count; $i++) {
            $xml .= '<item><title>Dmasiv news '.$day.' '.$i.'</title><link>https://news.google.com/rss/articles/'.$day.'-'.$i.'</link><pubDate>'.$day.'T12:00:00Z</pubDate><source url="https://publisher.example">Publisher</source></item>';
        }

        return $xml;
    }

    private function feed(string $items): string
    {
        return '<rss><channel>'.$items.'</channel></rss>';
    }

    private function start(array $extra = []): NewsCollection
    {
        $this->actingAs(User::factory()->create());
        $response = $this->postJson('/api/discovery/news/refresh', $extra + ['q' => 'dmasiv', 'from' => '2026-11-01', 'to' => '2026-11-02'])->assertStatus(202);

        return NewsCollection::findOrFail($response->json('collection.id'));
    }

    public function test_blank_keyword_uses_headline_feed_and_filters_dates_without_splitting_same_feed(): void
    {
        Queue::fake();
        Http::fake(['news.google.com/*' => Http::response($this->feed($this->items('2026-11-01', 100).$this->items('2026-10-01', 1)), 200)]);
        $run = $this->start(['q' => '']);
        (new CollectNewsRange($run->id))->handle(app(OnlineNews::class));
        $run->refresh();
        $this->assertSame('partial', $run->status);
        $this->assertSame(100, $run->articles()->count());
        $this->assertSame([], $run->pending_windows);
        $this->assertSame(1, $run->requests_completed);
        Http::assertSent(fn ($request) => $request->url() === 'https://news.google.com/rss?hl=id&gl=ID&ceid=ID%3Aid');
        Http::assertSentCount(1);
        $this->getJson('/api/discovery/news/collections/'.$run->id)->assertOk()->assertJsonPath('coverage', 'Tanpa keyword: feed berita utama terbaru disaring sesuai tanggal. Ini bukan seluruh arsip berita pada rentang tersebut. Masukkan keyword untuk pencarian arsip berdasarkan tanggal.');
    }

    public function test_gallery_title_filter_applies_inside_owned_collection_with_dates_and_literal_wildcards(): void
    {
        Queue::fake();
        Http::fake(['news.google.com/*' => Http::response($this->feed($this->items('2026-11-01', 2).$this->items('2026-11-02', 1)), 200)]);
        $run = $this->start();
        (new CollectNewsRange($run->id))->handle(app(OnlineNews::class));
        $article = $run->articles()->first();
        $article->update(['title' => 'Anggaran naik 10%_real']);
        $this->getJson('/api/discovery/news?collection='.$run->id.'&title_q='.urlencode('10%_').'&from=2026-11-01&to=2026-11-01&per_page=12')
            ->assertOk()->assertJsonPath('results.total', 1)->assertJsonPath('results.data.0.id', $article->id);
        $this->getJson('/api/discovery/news?collection='.$run->id.'&title_q=tidak_ada')->assertOk()->assertJsonPath('results.total', 0);
        $this->actingAs(User::factory()->create())->getJson('/api/discovery/news?collection='.$run->id.'&title_q=Anggaran')->assertNotFound();
    }

    public function test_connection_failure_retries_once_and_includes_end_of_day_in_utc(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            if (++$attempts === 1) {
                throw new ConnectionException('temporary connection error');
            }

            return Http::response($this->feed('<item><title>Late UTC news</title><link>https://news.google.com/rss/articles/late</link><pubDate>2026-11-01T23:59:59Z</pubDate></item>'), 200);
        });
        $user = User::factory()->create();
        $result = app(OnlineNews::class)->collect($user->id, '', '2026-11-01', '2026-11-01');
        $this->assertSame(2, $attempts);
        $this->assertSame(1, $result['count']);
    }

    public function test_date_windows_collect_more_than_one_hundred_unique_links_and_paginate_all_results(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(['news.google.com/rss*' => Http::sequence()
            ->push($this->feed($this->items('2026-11-01', 60).$this->items('2026-11-02', 40)))
            ->push($this->feed($this->items('2026-11-01', 60)))
            ->push($this->feed($this->items('2026-11-02', 60)))]);
        $run = $this->start();
        $this->postJson('/api/discovery/news/refresh', ['q' => 'dmasiv', 'from' => '2026-11-01', 'to' => '2026-11-02'])->assertJsonPath('collection.id', $run->id);
        $this->assertDatabaseCount('news_collections', 1);
        for ($i = 0; $i < 3; $i++) {
            (new CollectNewsRange($run->id))->handle(new OnlineNews);
        }
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame(120, $run->articles()->count());
        $this->assertDatabaseCount('news_articles', 120);
        $this->getJson('/api/discovery/news?collection='.$run->id.'&from=2026-11-01&to=2026-11-02&per_page=25&page=5')->assertOk()
            ->assertJsonPath('results.total', 120)->assertJsonCount(20, 'results.data')->assertJsonPath('metrics.total_articles', 120)->assertJsonPath('metrics.publishers', 1);
        Http::assertSentCount(3);
    }

    public function test_single_day_at_provider_limit_is_partial_instead_of_claiming_every_article_was_collected(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(['news.google.com/rss*' => Http::response($this->feed($this->items('2026-11-01', 100)))]);
        $run = $this->start(['to' => '2026-11-01']);
        (new CollectNewsRange($run->id))->handle(new OnlineNews);
        $this->getJson('/api/discovery/news/collections/'.$run->id)->assertOk()->assertJsonPath('status', 'partial')->assertJsonPath('articles_count', 100)->assertJsonPath('saturated_days.0', '2026-11-01');
        $this->postJson('/api/discovery/news/collections/'.$run->id.'/resume')->assertUnprocessable();
    }

    public function test_provider_failure_preserves_window_and_can_resume_without_losing_prior_results(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(['news.google.com/rss*' => Http::sequence()->push('', 503)->push($this->feed($this->items('2026-11-01', 2)))]);
        $run = $this->start();
        (new CollectNewsRange($run->id))->handle(new OnlineNews);
        $this->getJson('/api/discovery/news/collections/'.$run->id)->assertJsonPath('status', 'paused')->assertJsonPath('pending_windows', 1);
        $this->postJson('/api/discovery/news/collections/'.$run->id.'/resume')->assertOk()->assertJsonPath('status', 'queued');
        (new CollectNewsRange($run->id))->handle(new OnlineNews);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame(2, $run->articles()->count());
        $this->actingAs(User::factory()->create())->getJson('/api/discovery/news/collections/'.$run->id)->assertNotFound();
        $this->getJson('/api/discovery/news?collection='.$run->id)->assertNotFound();
        $this->postJson('/api/discovery/news/collections/'.$run->id.'/resume')->assertNotFound();
    }

    public function test_publication_date_filter_excludes_outside_and_unknown_dates_and_validates_range(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(['news.google.com/rss*' => Http::response($this->feed($this->items('2026-10-20', 1).$this->items('2026-11-01', 1).'<item><title>Unknown date</title><link>https://news.google.com/rss/articles/unknown</link></item>'))]);
        $run = $this->start();
        (new CollectNewsRange($run->id))->handle(new OnlineNews);
        $this->assertSame(1, $run->articles()->count());
        $this->assertSame(1, $run->fresh()->unknown_dates);
        $this->assertSame('partial', $run->fresh()->status);
        $this->postJson('/api/discovery/news/refresh', ['from' => '2026-11-01'])->assertUnprocessable();
        $this->postJson('/api/discovery/news/refresh', ['from' => '2026-11-02', 'to' => '2026-11-01'])->assertUnprocessable();
        $this->getJson('/api/discovery/news?from=2026-11-02&to=2026-11-01')->assertUnprocessable();
        $this->getJson('/api/discovery/news?from=2026-11-02&to=2026-11-02')->assertJsonPath('metrics.total_articles', 0);
    }
}
