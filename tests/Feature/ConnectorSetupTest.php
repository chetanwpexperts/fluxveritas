<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
class ConnectorSetupTest extends TestCase {
    use RefreshDatabase;
    private function user(string $slug,string $role='owner'): User{
        $org=Organization::create(['name'=>$slug,'slug'=>$slug]);
        $u=new User(['name'=>$slug,'email'=>$slug.'@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_guided_save_and_verification_are_explicit_and_scoped(): void{
        Http::fake(['https://api.github.com/*'=>Http::response([])]);
        $a=$this->user('a');$b=$this->user('b');
        $this->actingAs($a)->get('/integrations/setup/github')->assertOk()->assertSee('Prepare access');
        $this->post('/integrations',['guided'=>1,'driver'=>'github','resource'=>'example/project','credential'=>'private-token'])->assertRedirect();
        $c=ToolConnection::firstOrFail();
        Http::assertNothingSent();
        $this->get('/integrations/'.$c->id)->assertOk()->assertSee('Not verified')->assertDontSee('private-token');
        $this->post('/integrations/'.$c->id.'/sync')->assertRedirect();
        $this->get('/integrations/'.$c->id)->assertOk()->assertSee('Succeeded');
        Http::assertSentCount(1);
        $c->update(['auto_sync'=>true,'next_sync_at'=>now()->addHour()]);
        $this->post('/integrations',['guided'=>1,'driver'=>'github','resource'=>'example/project','credential'=>'replacement-token'])->assertRedirect('/integrations/'.$c->id);
        $this->assertFalse($c->fresh()->auto_sync);
        $this->assertNull($c->fresh()->last_synced_at);
        $this->actingAs($b)->get('/integrations/'.$c->id)->assertNotFound();
        $this->post('/integrations/'.$c->id.'/sync')->assertNotFound();
    }
    public function test_restricted_and_unknown_connector_setup(): void{
        config(['fluxconnect.rest_hosts'=>[]]);
        $this->actingAs($this->user('owner'))->get('/integrations/setup/rest')->assertOk()->assertSee('REST setup is disabled');
        $this->get('/integrations/setup/slack')->assertNotFound();
        $this->actingAs($this->user('viewer','viewer'))->get('/integrations/setup/github')->assertForbidden();
    }
}
