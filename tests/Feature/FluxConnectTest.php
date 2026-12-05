<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\IntegrationEvent;
class FluxConnectTest extends TestCase {
    use RefreshDatabase;
    private function owner(string $email): User {
        $org=Organization::create(['name'=>$email,'slug'=>$email]);
        $user=new User(['name'=>'Owner','email'=>$email,'password'=>'secure-password-123']);
        $user->organization_id=$org->id;$user->role='owner';$user->is_active=true;$user->save();return $user;
    }
    public function test_import_is_idempotent_and_tenant_scoped(): void {
        Http::fake(['https://api.github.com/repos/example/project/commits*'=>Http::response([['sha'=>str_repeat('a',40),'commit'=>['committer'=>['date'=>'2026-12-01T00:00:00Z'],'message'=>'private message']]])]);
        $a=$this->owner('a@example.com');$b=$this->owner('b@example.com');
        $this->actingAs($a)->post('/integrations',['resource'=>'example/project','credential'=>'secret-token'])->assertRedirect();
        Http::assertNothingSent();
        $c=ToolConnection::firstOrFail();
        $this->assertNotSame('secret-token',$c->getRawOriginal('credential'));
        $this->post('/integrations/'.$c->id.'/sync')->assertRedirect();
        $this->post('/integrations/'.$c->id.'/sync')->assertRedirect();
        $this->assertDatabaseCount('integration_events',1);
        $this->assertDatabaseCount('sync_runs',2);
        $this->assertSame(['repository'=>'example/project'],IntegrationEvent::firstOrFail()->metadata);
        $this->actingAs($b)->get('/integrations')->assertOk()->assertDontSee('example/project');
        $this->post('/integrations/'.$c->id.'/sync')->assertNotFound();
        $this->delete('/integrations/'.$c->id)->assertNotFound();
        Http::assertSentCount(2);
        $this->actingAs($a)->delete('/integrations/'.$c->id)->assertRedirect();
        $this->assertDatabaseCount('integration_events',0);
    }
    public function test_failed_sync_does_not_mark_success(): void {
        Http::fake(['https://api.github.com/*'=>Http::response([],403)]);
        $a=$this->owner('a@example.com');
        $this->actingAs($a)->post('/integrations',['resource'=>'example/project','credential'=>'secret-token']);
        $c=ToolConnection::firstOrFail();
        $this->post('/integrations/'.$c->id.'/sync')->assertRedirect();
        $this->assertNull($c->fresh()->last_synced_at);
        $this->assertDatabaseCount('integration_events',0);
    }
}
