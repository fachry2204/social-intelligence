<?php

namespace Tests\Feature;

use App\Models\CollectionJob;
use App\Models\MonitoringProject;
use App\Models\NewsArticle;
use App\Models\SocialConnection;
use App\Models\SocialPost;
use App\Models\User;
use App\Services\OnlineNews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private function feed(): string
    {
        $date = now()->subHour()->toRfc2822String();

        return '<?xml version="1.0"?><rss><channel><title>News</title><item><title>Banjir Jakarta - Publisher One</title><link>https://news.google.com/rss/articles/one</link><pubDate>'.$date.'</pubDate><source url="https://publisher.example">Publisher One</source></item><item><title>Banjir mengganggu transportasi Jakarta</title><link>https://news.google.com/rss/articles/two</link><pubDate>'.$date.'</pubDate><source url="https://publisher2.example">Publisher Two</source></item></channel></rss>';
    }

    private function project(User $user, string $mode): MonitoringProject
    {
        return MonitoringProject::create(['user_id' => $user->id, 'name' => 'Project '.$mode, 'platforms' => ['instagram', 'facebook', 'threads', 'tiktok', 'x'], 'monitoring_mode' => $mode, 'starts_at' => now()->subDays(3), 'status' => 'active', 'is_demo' => false]);
    }

    private function addPost(MonitoringProject $project, string $id, string $platform, string $source): SocialPost
    {
        return SocialPost::create(['monitoring_project_id' => $project->id, 'platform' => $platform, 'external_id' => $id, 'source_type' => $source,
            'text' => 'Banjir Jakarta mengganggu transportasi', 'published_at' => now()->subHour(), 'collected_at' => now(), 'is_demo' => false]);
    }

    public function test_discovery_endpoints_require_authentication(): void
    {
        foreach (['social', 'news', 'hot'] as $section) {
            $this->getJson('/api/discovery/'.$section)->assertUnauthorized();
        }
        $this->postJson('/api/discovery/news/refresh')->assertUnauthorized();
        $this->postJson('/api/discovery/social/search', ['q' => 'dmasiv'])->assertUnauthorized();
    }

    public function test_social_search_reports_blocked_sources_instead_of_claiming_a_search_was_started(): void
    {
        Queue::fake();
        config(['intelligence.public_sources.instagram_approved' => false, 'intelligence.public_sources.threads_approved' => false]);
        $user = User::factory()->create();
        $project = $this->project($user, 'public_listening');
        $response = $this->actingAs($user)->postJson('/api/discovery/social/search', ['q' => 'dmasiv', 'project' => $project->id])->assertOk()
            ->assertJsonPath('status', 'not_started')->assertJsonPath('query', 'dmasiv')->assertJsonPath('collection_ids', []);
        $this->assertCount(5, $response->json('platforms'));
        foreach ($response->json('platforms') as $platform) {
            $this->assertSame('blocked', $platform['status']);
            $this->assertNotEmpty($platform['reason']);
        }
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('collection_jobs', 0);
        $this->postJson('/api/discovery/social/search', ['q' => '   '])->assertUnprocessable();
    }

    public function test_ready_search_queues_only_the_entered_query_and_selected_platform(): void
    {
        Queue::fake();
        config(['intelligence.public_sources.threads_approved' => true]);
        $user = User::factory()->create();
        $project = $this->project($user, 'public_listening');
        $project->keywords()->createMany([['value' => 'dmasiv'], ['value' => 'different-query']]);
        $connection = SocialConnection::create(['user_id' => $user->id, 'platform' => 'threads', 'platform_user_id' => '123', 'username' => 'credential', 'status' => 'connected', 'login_mode' => 'threads', 'permissions' => ['threads_keyword_search']]);
        $connection->token()->create(['access_token' => 'fake-token', 'is_non_expiring' => true]);
        $this->actingAs($user)->postJson('/api/discovery/social/search', ['q' => 'dmasiv', 'platform' => 'threads', 'project' => $project->id])
            ->assertOk()->assertJsonPath('status', 'queued')->assertJsonPath('platforms.threads.status', 'queued');
        $this->assertDatabaseCount('collection_jobs', 1);
        $this->assertSame('dmasiv', CollectionJob::first()->coverage['query']);
        $this->assertSame('threads', CollectionJob::first()->platform);
        $this->postJson('/api/discovery/social/search', ['q' => 'dmasiv', 'platform' => 'threads', 'project' => $project->id])->assertOk()->assertJsonPath('status', 'not_started');
        $this->assertDatabaseCount('collection_jobs', 1);
    }

    public function test_search_cannot_modify_project_rules_or_access_another_users_project(): void
    {
        Queue::fake();
        config(['intelligence.public_sources.threads_approved' => true]);
        $user = User::factory()->create();
        $project = $this->project($user, 'public_listening');
        $project->keywords()->create(['value' => 'saved-rule']);
        $connection = SocialConnection::create(['user_id' => $user->id, 'platform' => 'threads', 'platform_user_id' => '123', 'username' => 'credential', 'status' => 'connected', 'permissions' => ['threads_keyword_search']]);
        $connection->token()->create(['access_token' => 'fake-token', 'is_non_expiring' => true]);
        $response = $this->actingAs($user)->postJson('/api/discovery/social/search', ['q' => 'different-rule', 'platform' => 'threads', 'project' => $project->id])
            ->assertOk()->assertJsonPath('status', 'not_started');
        $this->assertStringContainsString('Tambahkan query', $response->json('platforms.threads.reason'));
        $this->assertSame(['saved-rule'], $project->keywords()->pluck('value')->all());
        $this->actingAs(User::factory()->create())->postJson('/api/discovery/social/search', ['q' => 'saved-rule', 'project' => $project->id])->assertNotFound();
        Queue::assertNothingPushed();
    }

    public function test_instagram_search_requires_a_hashtag_instead_of_silently_changing_a_keyword(): void
    {
        Queue::fake();
        config(['intelligence.public_sources.instagram_approved' => true]);
        $user = User::factory()->create();
        $project = $this->project($user, 'public_listening');
        $project->hashtags()->create(['value' => 'dmasiv']);
        $connection = SocialConnection::create(['user_id' => $user->id, 'platform' => 'instagram', 'platform_user_id' => '123', 'username' => 'credential', 'status' => 'connected', 'login_mode' => 'unified', 'permissions' => ['instagram_basic']]);
        $connection->token()->create(['access_token' => 'fake-token', 'is_non_expiring' => true]);
        $response = $this->actingAs($user)->postJson('/api/discovery/social/search', ['q' => 'dmasiv', 'platform' => 'instagram', 'project' => $project->id])->assertOk()->assertJsonPath('status', 'not_started');
        $this->assertStringContainsString('#hashtag', $response->json('platforms.instagram.reason'));
        $this->assertDatabaseCount('collection_jobs', 0);
        $this->postJson('/api/discovery/social/search', ['q' => '#DMASIV', 'platform' => 'instagram', 'project' => $project->id])->assertOk()->assertJsonPath('status', 'queued');
        $this->assertDatabaseCount('collection_jobs', 1);
        $this->assertSame('dmasiv', CollectionJob::first()->coverage['query']);
    }

    public function test_social_search_includes_five_platforms_and_excludes_owned_records_and_other_users(): void
    {
        $user = User::factory()->create();
        $public = $this->project($user, 'public_listening');
        foreach (['instagram', 'facebook', 'threads', 'tiktok', 'x'] as $platform) {
            $this->addPost($public, 'public-'.$platform, $platform, 'public_import');
        }
        $owned = $this->project($user, 'owned_account');
        $this->addPost($owned, 'owned', 'instagram', 'post');
        $other = $this->project(User::factory()->create(), 'public_listening');
        $this->addPost($other, 'another-user', 'x', 'public_import');
        $this->actingAs($user)->getJson('/api/discovery/social?q=Banjir')->assertOk()->assertJsonPath('results.total', 5);
        $this->getJson('/api/discovery/social?platform=x')->assertJsonPath('results.total', 1)->assertJsonPath('results.data.0.platform', 'x');
        $this->getJson('/api/discovery/social?project='.$owned->id)->assertJsonPath('results.total', 0);
        $this->getJson('/api/projects')->assertJsonCount(1);
        $this->getJson('/api/dashboard')->assertJsonPath('totals.posts', 5);
        $this->assertDatabaseCount('social_posts', 7);
    }

    public function test_news_refresh_fetches_real_shape_deduplicates_and_is_tenant_scoped(): void
    {
        Http::preventStrayRequests();
        Http::fake(['news.google.com/rss*' => Http::response($this->feed(), 200, ['Content-Type' => 'application/rss+xml'])]);
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/discovery/news/refresh', ['q' => 'banjir'])->assertOk()->assertJsonPath('count', 2);
        $this->postJson('/api/discovery/news/refresh', ['q' => 'banjir'])->assertOk();
        $this->assertDatabaseCount('news_articles', 2);
        $this->getJson('/api/discovery/news?q=banjir')->assertJsonPath('results.total', 2)->assertJsonPath('results.data.0.provider', 'Google News RSS');
        $this->actingAs(User::factory()->create())->getJson('/api/discovery/news')->assertJsonPath('results.total', 0);
        Http::assertSentCount(1);
    }

    public function test_news_unavailable_does_not_replace_old_data_with_fabricated_results(): void
    {
        Http::preventStrayRequests();
        Http::fake(['news.google.com/rss*' => Http::response('', 503)]);
        $this->actingAs(User::factory()->create())->postJson('/api/discovery/news/refresh')->assertStatus(503)->assertJsonPath('reason', 'news_provider_unavailable');
        $this->assertDatabaseCount('news_articles', 0);
    }

    public function test_news_feed_rejects_xml_entities_and_external_link_hosts(): void
    {
        Http::preventStrayRequests();
        Http::fake(['news.google.com/rss*' => Http::sequence()->push('<!DOCTYPE rss [<!ENTITY test SYSTEM "file:///secret">]><rss/>')->push('<rss><channel><item><title>Fake</title><link>https://attacker.test/article</link></item></channel></rss>')]);
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/discovery/news/refresh')->assertStatus(503)->assertJsonPath('reason', 'news_invalid_feed');
        $this->postJson('/api/discovery/news/refresh', ['q' => 'different-query'])->assertOk()->assertJsonPath('count', 0);
        $this->assertDatabaseCount('news_articles', 0);
    }

    public function test_hot_topics_mix_public_social_with_news_deduplicate_and_exclude_owned_content(): void
    {
        $user = User::factory()->create();
        $public = $this->project($user, 'public_listening');
        $this->addPost($public, 'same-id', 'x', 'public_import');
        $this->addPost($this->project($user, 'public_listening'), 'same-id', 'x', 'public_import');
        $this->addPost($this->project($user, 'owned_account'), 'owned', 'instagram', 'post');
        Http::preventStrayRequests();
        Http::fake(['news.google.com/rss*' => Http::response($this->feed())]);
        app(OnlineNews::class)->collect($user->id);
        $response = $this->actingAs($user)->getJson('/api/discovery/hot')->assertOk()->assertJsonPath('coverage.social_documents_48h', 1)->assertJsonPath('coverage.news_documents_48h', 2);
        $topic = collect($response->json('topics'))->firstWhere('topic', 'banjir');
        $this->assertSame(3, $topic['mentions']);
        $this->assertSame(1, $topic['social_mentions']);
        $this->assertSame(2, $topic['news_mentions']);
        $this->assertTrue($topic['cross_channel']);
        $this->assertNull($topic['change_percent']);
    }

    public function test_news_retention_is_applied_without_requiring_old_social_posts(): void
    {
        $user = User::factory()->create(['retention_days' => 7]);
        NewsArticle::create(['user_id' => $user->id, 'url_hash' => hash('sha256', 'old'), 'url' => 'https://news.google.com/old', 'title' => 'Old article', 'provider' => 'test', 'collected_at' => now()->subDays(8)]);
        $this->artisan('data:prune')->assertSuccessful();
        $this->assertDatabaseCount('news_articles', 1);
        $this->artisan('data:prune --execute')->assertSuccessful();
        $this->assertDatabaseCount('news_articles', 0);
    }
}
