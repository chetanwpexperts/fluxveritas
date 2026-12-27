<?php
namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $org = Organization::create(['name' => 'Rate', 'slug' => 'rate']);
        $u = new User(['name' => 'Owner', 'email' => 'rate@example.com', 'password' => 'secure-password-123']);
        $u->organization_id = $org->id; $u->role = 'owner'; $u->is_active = true; $u->email_verified_at = now(); $u->save();
        return $u;
    }

    public function test_browsing_other_pages_does_not_block_a_page_in_another_area(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        // Twelve page views across other areas used to exhaust the shared counter of the 10-per-minute MCP area.
        foreach (['/projects', '/activity', '/control', '/workflows', '/rules', '/integrations/webhooks', '/billing', '/members', '/goals', '/memory', '/agents'] as $path) {
            $this->get($path);
        }
        $this->get('/mcp')->assertOk();
        $this->get('/mcp/execution')->assertOk();
    }

    public function test_viewing_does_not_use_the_save_budget_and_saves_stay_limited(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        for ($i = 0; $i < 25; $i++) {
            $this->get('/mcp')->assertOk();
        }
        // Writes in the MCP area keep their own limit of 10 per minute.
        $statuses = [];
        for ($i = 0; $i < 11; $i++) {
            $statuses[] = $this->post('/mcp/999999/discover')->getStatusCode();
        }
        $this->assertNotContains(429, array_slice($statuses, 0, 10));
        $this->assertSame(429, $statuses[10]);
    }
}
