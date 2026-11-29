<?php

namespace Tests\Feature;

use App\Jobs\QueueHealthCheck;
use App\Models\Alert;
use App\Models\MonitoringProject;
use App\Models\OauthToken;
use App\Models\SocialConnection;
use App\Models\SocialPost;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class IntelligenceTest extends TestCase
{
    use RefreshDatabase;

    private function demo(): User
    {
        $this->seed(DatabaseSeeder::class);

        return User::where('email', 'demo@socialintelligence.local')->firstOrFail();
    }

    public function test_api_requires_authentication(): void
    {
        foreach (['user', 'dashboard', 'projects', 'mentions', 'connections', 'alerts', 'reports', 'accounts', 'system'] as $path) {
            $this->getJson('/api/'.$path)->assertUnauthorized();
        }
    }

    public function test_login_and_logout(): void
    {
        $user = $this->demo();
        $this->postJson('/login', ['username' => $user->username, 'password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/login', ['username' => $user->username, 'password' => 'DemoOsint2026!'])->assertOk()->assertJsonPath('id', $user->id);
        $this->assertAuthenticatedAs($user);
        $this->postJson('/api/logout')->assertNoContent();
        $this->assertGuest('web');
        Auth::forgetGuards();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_registration_uses_analyst_role_and_empty_workspace(): void
    {
        $this->postJson('/register', ['name' => 'Analyst', 'username' => 'new_analyst', 'email' => 'new@example.test', 'password' => 'SafePassword2026!', 'password_confirmation' => 'SafePassword2026!', 'role_id' => 1])->assertCreated()->assertJsonPath('role.name', 'analyst');
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('totals.mentions', 0)->assertJsonPath('totals.engagement', null);
    }

    public function test_email_cannot_be_used_in_place_of_username(): void
    {
        $user = $this->demo();
        $this->postJson('/login', ['email' => $user->email, 'password' => 'DemoOsint2026!'])->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->assertGuest('web');
    }

    public function test_username_is_unique_and_required_on_registration(): void
    {
        $this->demo();
        $data = ['name' => 'Other', 'email' => 'other@example.test', 'password' => 'SafePassword2026!', 'password_confirmation' => 'SafePassword2026!'];
        $this->postJson('/register', $data)->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->postJson('/register', $data + ['username' => 'demo'])->assertUnprocessable()->assertJsonValidationErrors('username');
    }

    public function test_weak_password_is_rejected(): void
    {
        $this->postJson('/register', ['name' => 'Test', 'username' => 'test_analyst', 'email' => 'test@example.test', 'password' => 'short', 'password_confirmation' => 'short'])->assertUnprocessable();
    }

    public function test_dashboard_uses_database_counts(): void
    {
        $this->actingAs($this->demo())->getJson('/api/dashboard')->assertOk()->assertJsonPath('totals.posts', 144)->assertJsonPath('totals.comments', 288)->assertJsonPath('totals.mentions', 432)->assertJsonPath('totals.active_projects', 2)->assertJsonPath('sentiments.POSITIVE', 108)->assertJsonPath('sentiments.NEGATIVE', 108)->assertJsonPath('sentiments.UNANALYZED', 0)->assertJsonPath('demo', true);
    }

    public function test_absent_analysis_is_not_classified_as_neutral_or_uncertain(): void
    {
        $user = $this->demo();
        SocialPost::first()->analysis()->delete();
        $this->actingAs($user)->getJson('/api/dashboard')->assertOk()->assertJsonPath('sentiments.UNANALYZED', 1)->assertJsonPath('sentiments.NEUTRAL', 108)->assertJsonPath('sentiments.UNCERTAIN', 54);
    }

    public function test_login_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/login', ['username' => 'rate_limit', 'password' => 'incorrect'])->assertUnprocessable();
        }
        $this->postJson('/login', ['username' => 'rate_limit', 'password' => 'incorrect'])->assertStatus(429);
    }

    public function test_platform_and_project_filters_are_applied(): void
    {
        $user = $this->demo();
        $project = MonitoringProject::first();
        $expected = SocialPost::where('monitoring_project_id', $project->id)->where('platform', 'threads')->count();
        $this->actingAs($user)->getJson('/api/dashboard?project='.$project->id.'&platform=threads')->assertOk()->assertJsonPath('totals.posts', $expected)->assertJsonPath('totals.comments', $expected * 2);
    }

    public function test_comment_search_sentiment_and_pagination(): void
    {
        $this->actingAs($this->demo())->getJson('/api/mentions?type=comment&sentiment=NEGATIVE&per_page=5')->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('data.0.analysis.sentiment', 'NEGATIVE');
        $this->getJson('/api/mentions?type=comment&q=puskesmas')->assertOk()->assertJsonFragment(['topic' => 'Health']);
        $this->getJson('/api/mentions?type=comment&q=%25')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->demo())->getJson('/api/dashboard?platform=unknown_platform')->assertUnprocessable();
        $this->getJson('/api/dashboard?from=2026-11-04&to=2026-11-01')->assertUnprocessable();
        $this->getJson('/api/mentions?per_page=5000')->assertUnprocessable();
    }

    public function test_date_filter_can_return_true_empty_state(): void
    {
        $this->actingAs($this->demo())->getJson('/api/dashboard?from=2000-01-01&to=2000-01-02')->assertOk()->assertJsonPath('totals.mentions', 0)->assertJsonPath('totals.engagement', null);
    }

    public function test_users_cannot_read_another_users_content(): void
    {
        $owner = $this->demo();
        $other = User::factory()->create();
        $post = SocialPost::first();
        $this->actingAs($other)->getJson('/api/dashboard')->assertJsonPath('totals.mentions', 0);
        $this->getJson('/api/mentions/post/'.$post->id)->assertNotFound();
        $this->getJson('/api/dashboard?project='.$post->monitoring_project_id)->assertJsonPath('totals.mentions', 0);
        $this->patchJson('/api/alerts/'.Alert::first()->id.'/read')->assertNotFound();
    }

    public function test_demo_is_hidden_when_disabled(): void
    {
        $user = $this->demo();
        config(['intelligence.demo' => false]);
        $this->actingAs($user)->getJson('/api/dashboard')->assertJsonPath('demo', false)->assertJsonPath('totals.mentions', 0);
        $this->getJson('/api/projects')->assertExactJson([]);
    }

    public function test_production_cannot_serve_demo_even_with_flag_enabled(): void
    {
        $user = $this->demo();
        $this->app->instance('env', 'production');
        $this->actingAs($user)->getJson('/api/dashboard')->assertJsonPath('demo', false)->assertJsonPath('totals.mentions', 0);
    }

    public function test_seed_is_idempotent(): void
    {
        $this->demo();
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('social_posts', 144);
        $this->assertDatabaseCount('social_comments', 288);
    }

    public function test_detail_has_context_and_fixture_model(): void
    {
        $this->actingAs($this->demo())->getJson('/api/mentions/post/'.SocialPost::first()->id)->assertOk()->assertJsonCount(2, 'related_comments')->assertJsonPath('mention.analysis.model_version.version', 'demo-fixtures-v1')->assertJsonPath('mention.permalink', null);
    }

    public function test_oauth_tokens_are_encrypted_and_hidden(): void
    {
        $user = $this->demo();
        $connection = SocialConnection::create(['user_id' => $user->id, 'platform' => 'threads', 'platform_user_id' => '123', 'username' => 'test']);
        $token = OauthToken::create(['social_connection_id' => $connection->id, 'access_token' => 'secret-access-token', 'refresh_token' => 'secret-refresh-token']);
        $this->assertNotSame('secret-access-token', DB::table('oauth_tokens')->value('access_token'));
        $this->assertSame('secret-access-token', $token->fresh()->access_token);
        $this->assertArrayNotHasKey('access_token', $token->toArray());
        $this->actingAs($user)->getJson('/api/connections')->assertDontSee('secret-access-token')->assertJsonPath('oauth_available', false);
    }

    public function test_queue_dispatch_is_admin_only(): void
    {
        Queue::fake();
        $admin = $this->demo();
        $this->actingAs(User::factory()->create())->postJson('/api/system/queue-check')->assertForbidden();
        $this->actingAs($admin)->postJson('/api/system/queue-check')->assertAccepted();
        Queue::assertPushed(QueueHealthCheck::class);
    }

    public function test_queue_health_job_records_processing_time(): void
    {
        (new QueueHealthCheck)->handle();
        $this->assertSame('ok', Cache::get('queue_health')['status']);
    }

    public function test_settings_validate_and_persist(): void
    {
        $user = $this->demo();
        $this->actingAs($user)->patchJson('/api/settings', ['name' => 'Renamed', 'retention_days' => 30])->assertOk()->assertJsonPath('name', 'Renamed')->assertJsonPath('retention_days', 30);
        $this->patchJson('/api/settings', ['name' => 'Renamed', 'retention_days' => 1])->assertUnprocessable();
        $this->patchJson('/api/settings', ['name' => 'Renamed', 'retention_days' => 30, 'password' => 'NewPassword2026!', 'password_confirmation' => 'NewPassword2026!', 'current_password' => 'wrong'])->assertUnprocessable();
    }

    public function test_retention_dry_run_then_execute_cleans_children(): void
    {
        $this->demo();
        $post = SocialPost::first();
        $post->update(['collected_at' => now()->subDays(100)]);
        $this->artisan('data:prune')->assertSuccessful();
        $this->assertDatabaseHas('social_posts', ['id' => $post->id]);
        $this->artisan('data:prune --execute')->assertSuccessful();
        $this->assertDatabaseMissing('social_posts', ['id' => $post->id]);
        $this->assertDatabaseMissing('social_comments', ['social_post_id' => $post->id]);
        $this->assertDatabaseMissing('sentiment_analyses', ['analyzable_type' => SocialPost::class, 'analyzable_id' => $post->id]);
    }

    public function test_alert_can_be_marked_as_read(): void
    {
        $this->actingAs($this->demo())->patchJson('/api/alerts/'.Alert::first()->id.'/read')->assertOk();
        $this->assertNotNull(Alert::first()->read_at);
    }
}
