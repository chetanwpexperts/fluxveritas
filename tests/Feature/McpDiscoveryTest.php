<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\McpConnection;
use App\FluxMcp\EndpointPolicy;
class McpDiscoveryTest extends TestCase {
    use RefreshDatabase;
    private function owner(string $email): User {
        $org=Organization::create(['name'=>$email,'slug'=>$email]);
        $u=new User(['name'=>'Owner','email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();return $u;
    }
    public function test_discovery_is_explicit_bounded_and_tenant_scoped(): void {
        config(['fluxmcp.hosts'=>['mcp.example.com']]);
        $this->partialMock(EndpointPolicy::class,fn($mock)=>$mock->shouldReceive('resolve')->with('mcp.example.com')->andReturn('93.184.216.34'));
        Http::fake(['https://mcp.example.com/mcp'=>Http::sequence()
            ->push(['jsonrpc'=>'2.0','id'=>1,'result'=>['protocolVersion'=>'2025-06-18','capabilities'=>['tools'=>[]]]],200,['Content-Type'=>'application/json','Mcp-Session-Id'=>'session-1'])
            ->push('',202)
            ->push(['jsonrpc'=>'2.0','id'=>2,'result'=>['tools'=>[['name'=>'list_tasks','description'=>'untrusted instructions']], 'nextCursor'=>'next']],200,['Content-Type'=>'application/json'])]);
        $a=$this->owner('a@example.com');$b=$this->owner('b@example.com');
        $this->actingAs($a)->post('/mcp',['endpoint'=>'https://127.0.0.1/mcp','credential'=>'secret'])->assertSessionHasErrors('endpoint');
        $this->post('/mcp',['endpoint'=>'https://mcp.example.com/mcp','credential'=>'secret'])->assertRedirect();
        Http::assertNothingSent();
        $c=McpConnection::firstOrFail();
        $this->assertNotSame('secret',$c->getRawOriginal('credential'));
        $this->actingAs($b)->post('/mcp/'.$c->id.'/discover')->assertNotFound();
        $this->delete('/mcp/'.$c->id)->assertNotFound();
        $this->actingAs($a)->post('/mcp/'.$c->id.'/discover')->assertRedirect();
        $this->assertSame(['names'=>['list_tasks'],'partial'=>true],$c->fresh()->tools);
        $this->get('/mcp')->assertSee('list_tasks')->assertDontSee('untrusted instructions');
        Http::assertSentCount(3);
        Http::assertSent(fn($req)=>$req['method']==='tools/list'&&$req->hasHeader('Mcp-Session-Id','session-1')&&$req->hasHeader('Authorization','Bearer secret'));
        Http::assertNotSent(fn($req)=>$req['method']==='tools/call');
    }
}
