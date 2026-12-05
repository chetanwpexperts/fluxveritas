<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\IntegrationEvent;
use App\FluxConnect\RestEndpointPolicy;
class RestConnectorTest extends TestCase {
    use RefreshDatabase;
    public function test_approved_rest_mapping_and_network_policy(): void {
        config(['fluxconnect.rest_hosts'=>['api.example.com']]);
        $policy=$this->partialMock(RestEndpointPolicy::class,fn($mock)=>$mock->shouldReceive('resolve')->with('api.example.com')->andReturn('93.184.216.34'));
        Http::fake(['https://api.example.com/events'=>Http::response(['items'=>[['id'=>'e1','type'=>'task.done','time'=>'2026-12-01T00:00:00Z','private'=>'discard']]])]);
        $org=Organization::create(['name'=>'Example','slug'=>'example']);
        $u=new User(['name'=>'Owner','email'=>'owner@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();
        $data=['resource'=>'https://api.example.com/events','credential'=>'token','header_name'=>'X-API-Key','items_path'=>'items','external_id'=>'id','kind'=>'type','occurred_at'=>'time'];
        foreach(['http://api.example.com/events','https://127.0.0.1/events','https://api.example.com:443/events','https://api.example.com@evil.test/events','https://api.example.com/events?secret=1','https://evil.test/events'] as $bad){
            $this->actingAs($u)->post('/integrations/rest',array_replace($data,['resource'=>$bad]))->assertSessionHasErrors('resource');
        }
        $this->assertDatabaseCount('tool_connections',0);
        $this->actingAs($u)->post('/integrations/rest',$data)->assertRedirect();
        $c=ToolConnection::firstOrFail();
        $this->assertFalse($c->auto_sync);
        $this->assertNotSame('token',$c->getRawOriginal('credential'));
        $this->post('/integrations/'.$c->id.'/sync')->assertRedirect();
        $event=IntegrationEvent::firstOrFail();
        $this->assertSame('task.done',$event->kind);
        $this->assertSame([],$event->metadata);
        Http::assertSent(fn($request)=>$request->hasHeader('X-API-Key','token')&&$request->method()==='GET');
        Http::assertSentCount(1);
    }
}
