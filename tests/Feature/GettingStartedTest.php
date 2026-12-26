<?php
namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GettingStartedTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'owner', ?int $org = null): User
    {
        $org ??= Organization::create(['name' => $email, 'slug' => $email])->id;
        $u = new User(['name' => 'Person '.$email, 'email' => $email, 'password' => 'secure-password-123']);
        $u->organization_id = $org; $u->role = $role; $u->is_active = true; $u->save();
        return $u;
    }

    public function test_checklist_follows_real_records_and_can_be_hidden_by_owner_only(): void
    {
        $owner = $this->user('owner@example.com');
        $this->actingAs($owner)->get('/dashboard')->assertOk()->assertSee('Getting started · 0 of 6 done')->assertSee('Connect a tool');

        $owner->forceFill(['email_verified_at' => now()])->save();
        DB::table('webhook_sources')->insert(['organization_id' => $owner->organization_id, 'public_id' => (string) \Illuminate\Support\Str::uuid(), 'name' => 'Source', 'secret' => encrypt('s'), 'mapping' => json_encode(['id' => 'id', 'type' => 'type', 'timestamp' => 'timestamp']), 'created_at' => now(), 'updated_at' => now()]);
        $this->post('/rules', ['name' => 'Quiet day', 'condition' => 'event_below', 'window_hours' => 24, 'threshold' => 1])->assertRedirect();
        $this->get('/dashboard')->assertOk()->assertSee('Getting started · 3 of 6 done');

        $member = $this->user('member@example.com', 'member', $owner->organization_id);
        $this->get('/dashboard')->assertOk()->assertSee('Getting started · 4 of 6 done');
        $this->actingAs($member)->get('/dashboard')->assertOk()->assertDontSee('Getting started');
        $this->post('/dashboard/getting-started/dismiss')->assertForbidden();

        $this->actingAs($owner)->post('/dashboard/getting-started/dismiss')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk()->assertDontSee('Getting started ·');
        $this->assertTrue(json_decode(DB::table('organizations')->where('id', $owner->organization_id)->value('settings'), true)['getting_started_dismissed']);

        $other = $this->user('other@example.com');
        $this->actingAs($other)->get('/dashboard')->assertOk()->assertSee('Getting started · 0 of 6 done');
    }

    public function test_navigation_is_grouped_and_insights_open_only_when_used(): void
    {
        $owner = $this->user('nav@example.com');
        $this->actingAs($owner)->get('/dashboard')->assertOk()
            ->assertSeeInOrder(['Daily', 'AI &amp; automation', 'Connect', 'Insights', 'Administration'], false)
            ->assertSee('AI control')->assertSee('Activity')
            ->assertSee('<details class="nav-details" ><summary class="nav-group">Insights</summary>', false);
        $this->get('/executive')->assertOk()->assertSee('<details class="nav-details"  open ><summary class="nav-group">Insights</summary>', false);
    }
}
