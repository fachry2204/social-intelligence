<?php

namespace Tests\Feature;

use App\Jobs\CollectPublicConversation;
use App\Models\CollectionJob;
use App\Models\MonitoringProject;
use App\Models\SocialConnection;
use App\Models\SocialPost;
use App\Models\User;
use App\Services\MetaPlatform;
use App\Services\PublicListening;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PublicListeningTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge(['name' => 'Public transport issue', 'description' => 'Cross-account listening', 'platforms' => ['instagram', 'threads'],
            'status' => 'active', 'starts_at' => now()->subDay()->toDateString(), 'ends_at' => null, 'keywords' => ['transportasi'], 'hashtags' => ['jakarta'],
            'exclusions' => ['giveaway'], 'public_accounts' => [], 'match_mode' => 'any', 'auto_collect' => false, 'collection_interval_minutes' => 60], $overrides);
    }

    private function project(User $user, array $overrides = []): MonitoringProject
    {
        $id = $this->actingAs($user)->postJson('/api/projects', $this->payload($overrides))->assertCreated()->json('id');

        return MonitoringProject::findOrFail($id)->load(['keywords', 'hashtags', 'exclusions']);
    }

    private function upload(int $project, string $rows)
    {
        $csv = "platform,external_id,username,text,permalink,published_at,engagement\n".$rows;

        return $this->post('/api/projects/'.$project.'/import', ['source_name' => 'Research dataset', 'file' => UploadedFile::fake()->createWithContent('public.csv', $csv)], ['Accept' => 'application/json']);
    }

    private function credential(User $user, string $platform = 'instagram'): SocialConnection
    {
        $connection = SocialConnection::create(['user_id' => $user->id, 'platform' => $platform, 'platform_user_id' => '178900', 'username' => 'credential_owner',
            'status' => 'connected', 'permissions' => [$platform === 'instagram' ? 'instagram_basic' : 'threads_keyword_search'], 'login_mode' => 'unified']);
        $connection->token()->create(['access_token' => 'fake-token', 'is_non_expiring' => true]);

        return $connection;
    }

    public function test_public_project_can_be_created_without_a_social_account(): void
    {
        $user = User::factory()->create();
        $project = $this->project($user, ['hashtags' => ['#Jakarta'], 'public_accounts' => ['@PublicAccount']]);
        $this->assertSame('public_listening', $project->monitoring_mode);
        $this->assertSame('jakarta', $project->hashtags->first()->value);
        $this->assertSame(['publicaccount'], $project->public_accounts);
        $this->assertDatabaseCount('social_connections', 0);
        $this->getJson('/api/projects')->assertJsonCount(1);
    }

    public function test_project_validation_and_tenant_isolation(): void
    {
        $user = User::factory()->create();
        $project = $this->project($user);
        $this->postJson('/api/projects', $this->payload(['keywords' => [], 'hashtags' => []]))->assertUnprocessable();
        $this->actingAs(User::factory()->create())->patchJson('/api/projects/'.$project->id, $this->payload())->assertNotFound();
        $this->getJson('/api/projects/'.$project->id.'/collections')->assertNotFound();
        $this->postJson('/api/projects/'.$project->id.'/collect')->assertNotFound();
        $this->upload($project->id, '')->assertNotFound();
    }

    public function test_import_accepts_other_public_authors_filters_exclusions_and_deduplicates(): void
    {
        $project = $this->project(User::factory()->create());
        $time = now()->toIso8601String();
        $rows = "instagram,public-1,other_author,Transportasi #jakarta,https://www.instagram.com/p/one/,$time,12\n".
            "instagram,public-2,another_author,giveaway #jakarta,https://www.instagram.com/p/two/,$time,\n".
            "threads,public-3,someone_else,Unrelated content,https://www.threads.net/@someone_else/post/three,$time,\n";
        $this->upload($project->id, $rows)->assertOk()->assertJsonPath('inserted', 1)->assertJsonPath('excluded', 2);
        $this->upload($project->id, $rows)->assertOk()->assertJsonPath('inserted', 0)->assertJsonPath('duplicates', 1);
        $post = SocialPost::firstOrFail();
        $this->assertSame('other_author', $post->username);
        $this->assertSame('public_import', $post->source_type);
        $this->assertSame('Research dataset', $post->provenance['provider']);
        $this->assertNull($post->social_connection_id);
        $this->assertNull($post->analysis);
        $this->getJson('/api/dashboard')->assertJsonPath('totals.posts', 1)->assertJsonPath('sentiments.UNANALYZED', 1);
        $this->getJson('/api/mentions')->assertJsonPath('data.0.provenance.method', 'csv_import');
    }

    public function test_invalid_import_rolls_back_and_disallows_foreign_url_hosts(): void
    {
        $project = $this->project(User::factory()->create());
        $time = now()->toIso8601String();
        $rows = "instagram,1,author,transportasi,https://www.instagram.com/p/one/,$time,\n".
            "instagram,2,author,transportasi,https://instagram.com.attacker.test/p/two/,$time,\n";
        $this->upload($project->id, $rows)->assertUnprocessable();
        $this->assertDatabaseCount('social_posts', 0);
        $this->assertDatabaseCount('collection_jobs', 0);
    }

    public function test_public_import_supports_facebook_tiktok_and_x_with_platform_host_validation(): void
    {
        $project = $this->project(User::factory()->create(), ['platforms' => ['facebook', 'tiktok', 'x']]);
        $time = now()->toIso8601String();
        $rows = "facebook,fb-one,public_page,transportasi,https://www.facebook.com/public_page/posts/one/,$time,\n".
            "tiktok,tt-one,public_creator,transportasi,https://www.tiktok.com/@public_creator/video/123,$time,\n".
            "x,x-one,public_author,transportasi,https://x.com/public_author/status/123,$time,\n";
        $this->upload($project->id, $rows)->assertOk()->assertJsonPath('inserted', 3);
        $this->upload($project->id, "x,x-fake,public_author,transportasi,https://www.facebook.com/one/,$time,\n")->assertUnprocessable();
        $this->assertDatabaseCount('social_posts', 3);
    }

    public function test_match_all_dates_and_account_rule(): void
    {
        $project = $this->project(User::factory()->create(), ['match_mode' => 'all', 'public_accounts' => ['target']]);
        $service = new PublicListening;
        $record = ['platform' => 'instagram', 'text' => 'transportasi #jakarta', 'username' => 'target', 'hashtags' => ['jakarta'], 'published_at' => now()->toIso8601String()];
        $this->assertTrue($service->matches($project, $record));
        $this->assertFalse($service->matches($project, array_merge($record, ['username' => 'different'])));
        $this->assertFalse($service->matches($project, array_merge($record, ['published_at' => now()->subDays(10)->toIso8601String()])));
        $this->assertFalse($service->matches($project, array_merge($record, ['text' => 'transportasi giveaway'])));
    }

    public function test_collect_is_blocked_without_public_access_even_with_owned_account_token(): void
    {
        config(['intelligence.public_sources.instagram_approved' => false]);
        $user = User::factory()->create();
        $project = $this->project($user);
        $this->credential($user);
        $this->postJson('/api/projects/'.$project->id.'/collect')->assertUnprocessable();
        $this->assertDatabaseCount('collection_jobs', 0);
    }

    public function test_hashtag_collector_collects_other_authors_and_never_follows_next_host(): void
    {
        Queue::fake();
        config(['intelligence.public_sources.instagram_approved' => true]);
        $user = User::factory()->create();
        $project = $this->project($user, ['platforms' => ['instagram']]);
        $this->credential($user);
        $this->postJson('/api/projects/'.$project->id.'/collect')->assertAccepted();
        $this->postJson('/api/projects/'.$project->id.'/collect')->assertUnprocessable();
        $job = CollectionJob::firstOrFail();
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/ig_hashtag_search*' => Http::response(['data' => [['id' => '123']]]),
            'graph.facebook.com/123/recent_media*' => Http::response(['data' => [
                ['id' => 'public-1', 'caption' => 'Public transportasi #jakarta', 'timestamp' => now()->toIso8601String(), 'permalink' => 'https://www.instagram.com/p/one/'],
            ], 'paging' => ['next' => 'https://attacker.test/steal-token', 'cursors' => ['after' => 'safe-cursor']]]),
        ]);
        (new CollectPublicConversation($job->id))->handle(new MetaPlatform, new PublicListening);
        $post = SocialPost::firstOrFail();
        $this->assertNull($post->username); // API did not supply an author; do not assign the credential owner's username.
        $this->assertNull($post->engagement);
        $this->assertSame('public_hashtag', $post->source_type);
        $this->assertSame('safe-cursor', $job->fresh()->cursor);
        $this->assertFalse($job->fresh()->coverage['full_platform_coverage']);
        Http::assertSentCount(2);
        Queue::assertPushed(CollectPublicConversation::class);
    }

    public function test_threads_keyword_collector_and_provider_failure_are_visible(): void
    {
        Queue::fake();
        config(['intelligence.public_sources.threads_approved' => true]);
        $user = User::factory()->create();
        $project = $this->project($user, ['platforms' => ['threads'], 'hashtags' => []]);
        $this->credential($user, 'threads');
        $this->postJson('/api/projects/'.$project->id.'/collect')->assertAccepted();
        $job = CollectionJob::firstOrFail();
        Http::preventStrayRequests();
        Http::fake(['graph.threads.net/keyword_search*' => Http::sequence()->push(['data' => [
            ['id' => 'other-post', 'username' => 'other_public_author', 'text' => 'transportasi', 'timestamp' => now()->toIso8601String(), 'permalink' => 'https://www.threads.net/@other_public_author/post/one'],
        ]])->push(['error' => ['code' => 10]], 403)]);
        (new CollectPublicConversation($job->id))->handle(new MetaPlatform, new PublicListening);
        $this->assertSame('other_public_author', SocialPost::first()->username);
        $this->assertSame('completed', $job->fresh()->status);
        $this->postJson('/api/projects/'.$project->id.'/collect')->assertAccepted();
        $failedJob = CollectionJob::latest('id')->first();
        (new CollectPublicConversation($failedJob->id))->handle(new MetaPlatform, new PublicListening);
        $this->assertSame('failed', $failedJob->fresh()->status);
        $this->assertSame('permission_denied', $failedJob->fresh()->coverage['error']);
    }

    public function test_hashtag_quota_blocks_new_query_before_contacting_provider(): void
    {
        Queue::fake();
        config(['intelligence.public_sources.instagram_approved' => true]);
        $user = User::factory()->create();
        $project = $this->project($user, ['platforms' => ['instagram']]);
        $connection = $this->credential($user);
        for ($i = 0; $i < 30; $i++) {
            DB::table('public_hashtag_queries')->insert(['social_connection_id' => $connection->id, 'hashtag' => 'tag'.$i, 'queried_at' => now()]);
        }
        $this->postJson('/api/projects/'.$project->id.'/collect')->assertAccepted();
        Http::preventStrayRequests();
        Http::fake();
        $job = CollectionJob::firstOrFail();
        (new CollectPublicConversation($job->id))->handle(new MetaPlatform, new PublicListening);
        $this->assertSame('hashtag_weekly_quota', $job->fresh()->coverage['error']);
        Http::assertNothingSent();
    }

    public function test_page_limit_is_partial_and_never_claimed_as_complete_coverage(): void
    {
        Queue::fake();
        config(['intelligence.public_sources.threads_approved' => true]);
        $user = User::factory()->create();
        $project = $this->project($user, ['platforms' => ['threads'], 'hashtags' => []]);
        $this->credential($user, 'threads');
        $this->postJson('/api/projects/'.$project->id.'/collect')->assertAccepted();
        $job = CollectionJob::firstOrFail();
        $job->update(['pages_collected' => 2, 'cursor' => 'previous-page']);
        Http::preventStrayRequests();
        Http::fake(['graph.threads.net/keyword_search*' => Http::response(['data' => [], 'paging' => ['next' => 'https://attacker.test/', 'cursors' => ['after' => 'next-page']]])]);
        (new CollectPublicConversation($job->id))->handle(new MetaPlatform, new PublicListening);
        $this->assertSame('partial', $job->fresh()->status);
        $this->assertSame('page_limit_reached', $job->fresh()->coverage['stop_reason']);
        $this->assertTrue($job->fresh()->coverage['has_more']);
    }
}
