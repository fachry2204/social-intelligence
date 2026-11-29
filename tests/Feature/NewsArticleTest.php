<?php

namespace Tests\Feature;

use App\Models\NewsArticle;
use App\Models\User;
use App\Services\NewsPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NewsArticleTest extends TestCase
{
    use RefreshDatabase;

    private function article(User $user): NewsArticle
    {
        return NewsArticle::create(['user_id' => $user->id, 'url_hash' => hash('sha256', 'https://news.google.com/rss/articles/test'),
            'url' => 'https://news.google.com/rss/articles/test', 'title' => 'Berita uji', 'provider' => 'Google News RSS', 'collected_at' => now()]);
    }

    private function preview(): NewsPreview
    {
        $service = new class extends NewsPreview
        {
            protected function resolve(string $host): array
            {
                return $host === 'private.test' ? ['127.0.0.1'] : ['8.8.8.8'];
            }
        };
        $this->app->instance(NewsPreview::class, $service);

        return $service;
    }

    public function test_detail_is_owned_and_extracts_only_preview_metadata(): void
    {
        $this->preview();
        $owner = User::factory()->create();
        $article = $this->article($owner);
        Http::fake(['news.google.com/*' => Http::response('<html><meta property="og:image" content="https://images.example/photo.jpg"><meta property="og:description" content="Ringkasan sumber"><body>Full copyrighted article body</body></html>', 200, ['Content-Type' => 'text/html'])]);
        $this->getJson('/api/discovery/news/articles/'.$article->id)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/discovery/news/articles/'.$article->id)->assertNotFound();
        Http::assertNothingSent();
        $this->actingAs($owner)->getJson('/api/discovery/news/articles/'.$article->id)->assertOk()
            ->assertJsonPath('article.id', $article->id)->assertJsonPath('preview.image_url', 'https://images.example/photo.jpg')
            ->assertJsonPath('preview.description', 'Ringkasan sumber')->assertDontSee('Full copyrighted article body');
        $this->getJson('/api/discovery/news/articles/'.$article->id)->assertOk();
        Http::assertSentCount(1);
    }

    public function test_private_redirects_and_failed_previews_leave_detail_available(): void
    {
        $this->preview();
        $owner = User::factory()->create();
        $article = $this->article($owner);
        Http::fake(['news.google.com/*' => Http::response('', 302, ['Location' => 'https://private.test/secret'])]);
        $this->actingAs($owner)->getJson('/api/discovery/news/articles/'.$article->id)->assertOk()->assertJsonPath('preview.image_url', null);
        Http::assertSentCount(1);
    }

    public function test_metadata_drops_unsafe_images_and_generic_google_landing_pages(): void
    {
        $preview = $this->preview();
        foreach (['https://127.0.0.1/a', 'https://private.test/a', 'http://images.example/a', 'https://user:password@images.example/a', 'https://images.example:8443/a'] as $url) {
            $this->assertNull($preview->metadata('<meta property="og:image" content="'.$url.'">', 'https://news.google.com/a')['image_url']);
        }
        $this->assertNull($preview->metadata('<meta property="og:title" content="Google News"><meta property="og:image" content="https://images.example/logo.png">', 'https://news.google.com/a')['image_url']);
        $this->assertSame('https://images.example/photo.jpg', $preview->metadata('<meta property="og:image" content="/photo.jpg">', 'https://images.example/story')['image_url']);
        Http::preventStrayRequests();
    }

    public function test_google_redirect_is_resolved_to_declared_publisher_for_gallery_image(): void
    {
        $preview = $this->preview();
        $article = $this->article(User::factory()->create());
        $article->update(['url' => 'https://news.google.com/rss/articles/abcdefghijklmnopqrstuv', 'publisher_domain' => 'publisher.example']);
        $rpc = json_encode([['wrb.fr', 'Fbv4je', json_encode(['garturlres', 'https://publisher.example/story']), null, null, null, 'generic']]);
        Http::fake([
            'news.google.com/rss/*' => Http::response('<div data-n-a-sg="signature" data-n-a-ts="123456"></div>', 200, ['Content-Type' => 'text/html']),
            'news.google.com/_/*' => Http::response(")]}'\n\n".$rpc, 200),
            'publisher.example/*' => Http::response('<meta property="og:image" content="https://images.example/story.jpg">', 200, ['Content-Type' => 'text/html']),
        ]);
        $this->assertSame('https://images.example/story.jpg', $preview->forArticle($article)['image_url']);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '?rpcids=Fbv4je') && isset($request['f.req']));
        Http::assertSentCount(3);
    }

    public function test_google_block_does_not_retry_or_fetch_an_unrelated_publisher(): void
    {
        $preview = $this->preview();
        $article = $this->article(User::factory()->create());
        $article->update(['url' => 'https://news.google.com/rss/articles/abcdefghijklmnopqrstuv', 'publisher_domain' => 'publisher.example']);
        Http::fake([
            'news.google.com/rss/*' => Http::response('<div data-n-a-sg="signature" data-n-a-ts="123456"></div>', 200, ['Content-Type' => 'text/html']),
            'news.google.com/_/*' => Http::response('', 429),
        ]);
        $this->assertNull($preview->forArticle($article)['image_url']);
        Http::assertSentCount(2);
    }
}
