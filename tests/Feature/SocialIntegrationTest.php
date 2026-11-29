<?php

namespace Tests\Feature;

use App\Jobs\CollectConnectedAccount;
use App\Models\CollectionJob;
use App\Models\CollectionLog;
use App\Models\Role;
use App\Models\SocialConnection;
use App\Models\SocialPost;
use App\Models\User;
use App\Services\MetaPlatform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SocialIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->role()->associate(Role::firstOrCreate(['name' => 'admin']));
        $user->save();

        return $user;
    }

    private function configuration(): void
    {
        config(['app.url' => 'https://osint.example.test', 'intelligence.threads' => ['client_id' => 'test-client', 'client_secret' => 'test-secret', 'redirect_uri' => 'https://osint.example.test/oauth/threads/callback']]);
    }

    private function connection(User $user): SocialConnection
    {
        $connection = SocialConnection::create(['user_id' => $user->id, 'platform' => 'threads', 'platform_user_id' => '123', 'username' => 'authorized_account', 'status' => 'connected']);
        $connection->token()->create(['access_token' => 'sensitive-test-token', 'expires_at' => now()->addDays(5)]);

        return $connection;
    }

    public function test_missing_app_and_http_callback_prevent_oauth(): void
    {
        $this->actingAs($this->admin())->postJson('/api/connections/threads/authorize')->assertUnprocessable();
        $this->getJson('/api/connections')->assertJsonPath('platforms.threads.ready', false)->assertDontSee('test-secret');
    }

    public function test_connection_status_separates_public_access_from_login_and_hides_tokens(): void
    {
        config(['intelligence.public_sources.threads_approved' => false]);
        $user = $this->admin();
        $connection = $this->connection($user);
        $connection->update(['permissions' => ['threads_basic', 'threads_keyword_search']]);
        $this->actingAs($user)->getJson('/api/connections')->assertOk()
            ->assertJsonPath('connections.0.token_status', 'valid')
            ->assertJsonPath('public_sources.threads.credential_ready', true)
            ->assertJsonPath('public_sources.threads.approval_configured', false)
            ->assertJsonPath('public_sources.threads.ready', false)
            ->assertDontSee('sensitive-test-token');
        $this->actingAs($this->admin())->getJson('/api/connections')->assertOk()
            ->assertJsonCount(0, 'connections')
            ->assertJsonPath('public_sources.threads.credential_ready', false);
    }

    public function test_oauth_state_is_required_and_bound_to_user(): void
    {
        $this->configuration();
        $user = $this->admin();
        $response = $this->actingAs($user)->postJson('/api/connections/threads/authorize')->assertOk();
        parse_str(parse_url($response->json('url'), PHP_URL_QUERY), $query);
        $this->assertSame('threads.net', parse_url($response->json('url'), PHP_URL_HOST));
        Http::preventStrayRequests();
        $this->get('/oauth/threads/callback?state=wrong&code=secret-code')->assertForbidden();
        Http::assertNothingSent();
        $this->actingAs(User::factory()->create())->postJson('/api/connections/threads/authorize')->assertForbidden();
    }

    public function test_successful_oauth_stores_encrypted_token_and_verified_identity(): void
    {
        $this->configuration();
        $user = $this->admin();
        $response = $this->actingAs($user)->postJson('/api/connections/threads/authorize');
        parse_str(parse_url($response->json('url'), PHP_URL_QUERY), $query);
        Http::fake([
            'graph.threads.net/oauth/access_token' => Http::response(['access_token' => 'short-secret']),
            'graph.threads.net/access_token*' => Http::response(['access_token' => 'long-secret', 'expires_in' => 5184000]),
            'graph.threads.net/me/permissions*' => Http::response(['data' => [['permission' => 'threads_basic', 'status' => 'granted']]]),
            'graph.threads.net/me?*' => Http::response(['id' => '123', 'username' => 'verified_user']),
        ]);
        $this->get('/oauth/threads/callback?state='.$query['state'].'&code=test-code')->assertRedirect('/#/integrations?oauth=connected');
        $account = SocialConnection::firstOrFail();
        $this->assertSame('verified_user', $account->username);
        $this->assertSame('long-secret', $account->token->access_token);
        $this->getJson('/api/connections')->assertDontSee('long-secret')->assertDontSee('test-secret')->assertJsonPath('connections.0.token_status', 'valid');
        $this->get('/oauth/threads/callback?state='.$query['state'].'&code=test-code')->assertForbidden();
    }

    public function test_sync_is_tenant_scoped_and_queues_real_project(): void
    {
        Queue::fake();
        $user = $this->admin();
        $connection = $this->connection($user);
        $this->actingAs($this->admin())->postJson('/api/connections/'.$connection->id.'/sync')->assertNotFound();
        $this->actingAs($user)->postJson('/api/connections/'.$connection->id.'/sync')->assertAccepted();
        $this->assertDatabaseHas('monitoring_projects', ['user_id' => $user->id, 'is_demo' => false]);
        Queue::assertPushed(CollectConnectedAccount::class);
        $this->postJson('/api/connections/'.$connection->id.'/sync')->assertStatus(409);
    }

    public function test_collection_deduplicates_posts_and_never_invents_sentiment(): void
    {
        Queue::fake();
        $user = $this->admin();
        $connection = $this->connection($user);
        $this->actingAs($user)->postJson('/api/connections/'.$connection->id.'/sync');
        $job = CollectionJob::firstOrFail();
        Http::fake([
            'graph.threads.net/123/threads*' => Http::response(['data' => [['id' => 'post-1', 'text' => 'Content from an API contract fixture', 'timestamp' => '2026-11-04T10:00:00+0000', 'permalink' => 'https://www.threads.net/@authorized_account/post/example']]]),
            'graph.threads.net/post-1/replies*' => Http::response(['data' => [['id' => 'reply-1', 'text' => 'A reply fixture', 'timestamp' => '2026-11-04T10:01:00+0000']]]),
        ]);
        $collector = new CollectConnectedAccount($connection->id, $job->id);
        $collector->handle(new MetaPlatform);
        $collector->handle(new MetaPlatform);
        $this->assertDatabaseCount('social_posts', 1);
        $this->assertDatabaseCount('social_comments', 1);
        $this->assertDatabaseCount('sentiment_analyses', 0);
        $this->assertFalse(SocialPost::first()->is_demo);
        $this->assertNull(SocialPost::first()->engagement);
        // Owned-account records remain stored, but public discovery no longer includes them.
        $this->getJson('/api/dashboard')->assertJsonPath('sentiments.UNANALYZED', 0)->assertJsonPath('totals.mentions', 0);
    }

    public function test_permission_failure_is_partial_coverage_not_fabricated_zero(): void
    {
        Queue::fake();
        $user = $this->admin();
        $connection = $this->connection($user);
        $this->actingAs($user)->postJson('/api/connections/'.$connection->id.'/sync');
        $job = CollectionJob::firstOrFail();
        Http::fake([
            'graph.threads.net/123/threads*' => Http::response(['data' => [['id' => 'post-1', 'text' => 'API fixture']]]),
            'graph.threads.net/post-1/replies*' => Http::response(['error' => ['code' => 10, 'message' => 'Sensitive provider response must not be logged']], 403),
        ]);
        (new CollectConnectedAccount($connection->id, $job->id))->handle(new MetaPlatform);
        $this->assertSame('partial', $job->fresh()->status);
        $this->assertDatabaseHas('collection_logs', ['code' => 'permission_denied']);
        $this->assertStringNotContainsString('Sensitive provider response', CollectionLog::first()->message);
        $this->assertStringNotContainsString('sensitive-test-token', CollectionLog::first()->message);
    }

    public function test_post_pagination_queues_cursor_without_following_untrusted_next_url(): void
    {
        Queue::fake();
        $user = $this->admin();
        $connection = $this->connection($user);
        $this->actingAs($user)->postJson('/api/connections/'.$connection->id.'/sync');
        $job = CollectionJob::firstOrFail();
        Http::fake([
            'graph.threads.net/123/threads*' => Http::response(['data' => [['id' => 'post-1', 'text' => 'API fixture']], 'paging' => ['cursors' => ['after' => 'next-cursor'], 'next' => 'https://untrusted.invalid/next']]),
            'graph.threads.net/post-1/replies*' => Http::response(['data' => []]),
        ]);
        (new CollectConnectedAccount($connection->id, $job->id))->handle(new MetaPlatform);
        $this->assertSame('queued', $job->fresh()->status);
        $this->assertSame('next-cursor', $job->fresh()->cursor);
        Queue::assertPushed(CollectConnectedAccount::class, 2);
        Http::assertSentCount(2);
    }

    public function test_missing_pagination_cursor_cannot_be_reported_as_complete(): void
    {
        Queue::fake();
        $user = $this->admin();
        $connection = $this->connection($user);
        $this->actingAs($user)->postJson('/api/connections/'.$connection->id.'/sync');
        $job = CollectionJob::firstOrFail();
        Http::fake(['graph.threads.net/123/threads*' => Http::response(['data' => [], 'paging' => ['next' => 'https://graph.threads.net/next']])]);
        (new CollectConnectedAccount($connection->id, $job->id))->handle(new MetaPlatform);
        $this->assertSame('failed', $job->fresh()->status);
        $this->assertDatabaseHas('collection_logs', ['code' => 'invalid_pagination']);
    }
}
