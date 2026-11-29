<?php

namespace Tests\Feature;

use App\Models\MonitoringProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DomainLookupTest extends TestCase
{
    use RefreshDatabase;

    private function endpoint(User $owner): string
    {
        $project = MonitoringProject::create(['user_id' => $owner->id, 'name' => 'DNS', 'monitoring_mode' => 'public_listening', 'platforms' => ['threads'], 'starts_at' => now(), 'status' => 'active']);

        return "/api/projects/{$project->id}/domain-lookups";
    }

    public function test_lookup_saves_dns_answer_and_keeps_history_private(): void
    {
        Http::fake(['https://dns.google/resolve*' => Http::response(['Status' => 0, 'Answer' => [['name' => 'example.com.', 'type' => 1, 'TTL' => 300, 'data' => '192.0.2.1']]])]);
        $owner = User::factory()->create();
        $url = $this->endpoint($owner);
        $this->actingAs($owner)->postJson($url, ['domain' => 'Example.COM.', 'type' => 'A'])->assertCreated()->assertJsonPath('domain', 'example.com')->assertJsonPath('records.0.ttl', 300);
        $this->getJson($url)->assertOk()->assertJsonPath('total', 1);
        $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
        $this->postJson($url, ['domain' => 'example.com', 'type' => 'A'])->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_rejects_urls_and_does_not_save_resolver_failure(): void
    {
        Http::fake(['https://dns.google/resolve*' => Http::response(['Status' => 2])]);
        $owner = User::factory()->create();
        $url = $this->endpoint($owner);
        $this->actingAs($owner)->postJson($url, ['domain' => 'https://example.com', 'type' => 'A'])->assertUnprocessable();
        Http::assertNothingSent();
        $this->postJson($url, ['domain' => 'example.com', 'type' => 'MX'])->assertServiceUnavailable();
        $this->assertDatabaseCount('domain_lookups', 0);
    }
}
