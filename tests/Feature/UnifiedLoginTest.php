<?php

namespace Tests\Feature;

use App\Exceptions\PlatformApiException;
use App\Jobs\CollectConnectedAccount;
use App\Models\AuditLog;
use App\Models\CollectionJob;
use App\Models\Role;
use App\Models\SocialConnection;
use App\Models\User;
use App\Services\MetaPlatform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class UnifiedLoginTest extends TestCase
{
    use RefreshDatabase;

    private function setupUnified(): User
    {
        config(['app.url' => 'https://osint.example.test', 'intelligence.meta' => [
            'client_id' => '123456', 'client_secret' => 'fake-app-secret', 'redirect_uri' => 'https://osint.example.test/oauth/instagram/callback',
            'login_mode' => 'unified', 'config_id' => '987654', 'instagram_account_id' => '178900',
        ]]);
        $user = User::factory()->create();
        $user->role()->associate(Role::firstOrCreate(['name' => 'admin']));
        $user->save();

        return $user;
    }

    private function fakeApi(array $debug): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/oauth/access_token*' => Http::response(['access_token' => 'system-user-secret']),
            'graph.facebook.com/debug_token*' => Http::response(['data' => $debug]),
            'graph.facebook.com/178900?*' => Http::response(['id' => '178900', 'username' => 'verified_instagram']),
        ]);
    }

    public function test_authorization_uses_configuration_id_instead_of_instagram_scopes(): void
    {
        $this->setupUnified();
        $api = new MetaPlatform;
        parse_str(parse_url($api->authorizationUrl('instagram', 'test-state'), PHP_URL_QUERY), $query);
        $this->assertSame('987654', $query['config_id']);
        $this->assertArrayNotHasKey('scope', $query);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('true', $query['override_default_response_type']);
        $this->assertSame('test-state', $query['state']);
        $this->assertTrue($api->readiness('instagram')['ready']);
        config(['intelligence.meta.instagram_account_id' => null]);
        $this->assertFalse($api->readiness('instagram')['ready']);
    }

    public function test_oauth_verifies_instagram_asset_and_stores_explicit_non_expiring_token(): void
    {
        $user = $this->setupUnified();
        $this->fakeApi(['is_valid' => true, 'app_id' => '123456', 'expires_at' => 0, 'scopes' => ['instagram_basic', 'instagram_manage_comments']]);
        $response = $this->actingAs($user)->postJson('/api/connections/instagram/authorize')->assertOk();
        parse_str(parse_url($response->json('url'), PHP_URL_QUERY), $query);
        $this->get('/oauth/instagram/callback?code=test-code&state='.$query['state'])->assertRedirect('/#/integrations?oauth=connected');
        $connection = SocialConnection::firstOrFail();
        $this->assertSame('unified', $connection->login_mode);
        $this->assertSame('178900', $connection->platform_user_id);
        $this->assertSame('verified_instagram', $connection->username);
        $this->assertTrue($connection->token->isUsable());
        $this->assertTrue($connection->token->is_non_expiring);
        $this->assertNull($connection->token->expires_at);
        $this->getJson('/api/connections')->assertOk()->assertJsonPath('connections.0.token_status', 'valid')->assertDontSee('system-user-secret');
        Http::assertSentCount(3);
    }

    public function test_unknown_expiration_is_not_assumed_permanent(): void
    {
        $this->setupUnified();
        $this->fakeApi(['is_valid' => true, 'app_id' => '123456']);
        $this->expectException(PlatformApiException::class);
        (new MetaPlatform)->exchange('instagram', 'test-code');
    }

    public function test_unified_profile_can_verify_exact_assigned_asset_after_object_error(): void
    {
        $this->setupUnified();
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/178900?*' => Http::response(['error' => ['code' => 100, 'error_subcode' => 33]], 400),
            'graph.facebook.com/me/assigned_instagram_accounts?*' => Http::response(['data' => [
                ['id' => '999', 'username' => 'unrelated'], ['id' => '178900', 'username' => 'verified_instagram'],
            ]]),
        ]);
        $this->assertSame(['user_id' => '178900', 'username' => 'verified_instagram'], (new MetaPlatform)->profile('instagram', 'fake-token'));
    }

    public function test_unified_profile_does_not_substitute_another_assigned_account(): void
    {
        $this->setupUnified();
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/178900?*' => Http::response(['error' => ['code' => 100, 'error_subcode' => 33]], 400),
            'graph.facebook.com/me/assigned_instagram_accounts?*' => Http::response(['data' => [['id' => '999', 'username' => 'unrelated']]]),
        ]);
        $this->expectException(PlatformApiException::class);
        $this->expectExceptionMessage('instagram_selected_asset_unavailable');
        (new MetaPlatform)->profile('instagram', 'fake-token');
    }

    public function test_unified_profile_reports_empty_assignment(): void
    {
        $this->setupUnified();
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/178900?*' => Http::response(['error' => ['code' => 100, 'error_subcode' => 33]], 400),
            'graph.facebook.com/me/assigned_instagram_accounts?*' => Http::response(['data' => []]),
        ]);
        $this->expectException(PlatformApiException::class);
        $this->expectExceptionMessage('instagram_no_assigned_assets');
        (new MetaPlatform)->profile('instagram', 'fake-token');
    }

    public function test_failed_callback_records_only_safe_diagnostics(): void
    {
        $user = $this->setupUnified();
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/oauth/access_token*' => Http::response(['error' => [
            'code' => 100, 'error_subcode' => 36008, 'message' => 'sensitive-provider-text test-code fake-app-secret',
        ]], 400)]);
        $response = $this->actingAs($user)->postJson('/api/connections/instagram/authorize')->assertOk();
        parse_str(parse_url($response->json('url'), PHP_URL_QUERY), $query);
        $this->get('/oauth/instagram/callback?code=test-code&state='.$query['state'])
            ->assertRedirect('/#/integrations?oauth=failed&stage=exchange&reason=provider_error&provider_code=100&provider_subcode=36008');
        $audit = AuditLog::where('event', 'social.connection_failed')->firstOrFail();
        $this->assertSame('exchange', $audit->metadata['stage']);
        $this->assertSame(100, $audit->metadata['provider_code']);
        $this->assertStringNotContainsString('sensitive-provider-text', json_encode($audit->metadata));
        $this->assertStringNotContainsString('test-code', json_encode($audit->metadata));
        $this->assertStringNotContainsString('fake-app-secret', json_encode($audit->metadata));
        $this->assertDatabaseCount('social_connections', 0);
    }

    public function test_wrong_app_token_is_rejected(): void
    {
        $this->setupUnified();
        $this->fakeApi(['is_valid' => true, 'app_id' => 'different-app', 'expires_at' => 0]);
        $this->expectException(PlatformApiException::class);
        (new MetaPlatform)->exchange('instagram', 'test-code');
    }

    public function test_data_access_expiry_limits_system_token_lifetime(): void
    {
        $this->setupUnified();
        $expiry = now()->addDays(10)->timestamp;
        $this->fakeApi(['is_valid' => true, 'app_id' => '123456', 'expires_at' => 0, 'data_access_expires_at' => $expiry]);
        $token = (new MetaPlatform)->exchange('instagram', 'test-code');
        $this->assertFalse($token['is_non_expiring']);
        $this->assertSame($expiry, $token['expires_at']->timestamp);
    }

    public function test_collection_uses_connection_mode_when_global_mode_changes(): void
    {
        $user = $this->setupUnified();
        Queue::fake();
        $connection = SocialConnection::create(['user_id' => $user->id, 'platform' => 'instagram', 'platform_user_id' => '178900', 'username' => 'verified_instagram', 'status' => 'connected', 'login_mode' => 'unified']);
        $connection->token()->create(['access_token' => 'system-user-secret', 'is_non_expiring' => true]);
        $this->actingAs($user)->postJson('/api/connections/'.$connection->id.'/sync')->assertAccepted();
        config(['intelligence.meta.login_mode' => 'instagram']);
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/178900/media*' => Http::response(['data' => []])]);
        $job = CollectionJob::firstOrFail();
        (new CollectConnectedAccount($connection->id, $job->id))->handle(new MetaPlatform);
        $this->assertSame('completed', $job->fresh()->status);
        Http::assertSentCount(1);
    }
}
