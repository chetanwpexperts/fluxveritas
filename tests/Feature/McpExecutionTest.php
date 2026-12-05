<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\McpConnection;
use App\Models\McpRun;
use App\FluxMcp\EndpointPolicy;
class McpExecutionTest extends TestCase {
    use RefreshDatabase;
    private function owner(string $email): User {
        $org=Organization::create(['name'=>$email,'slug'=>$email]);
        $u=new User(['name'=>'Owner','email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();return $u;
    }
    public function test_permission_approval_and_no_duplicate_execution(): void{
        config(['fluxmcp.hosts'=>['mcp.example.com'],'fluxmcp.execution_enabled'=>false]);
        $this->partialMock(EndpointPolicy::class,fn($mock)=>$mock->shouldReceive('resolve')->andReturn('93.184.216.34'));
        Http::fake(['https://mcp.example.com/mcp'=>Http::sequence()
            ->push(['jsonrpc'=>'2.0','id'=>1,'result'=>['protocolVersion'=>'2025-06-18','capabilities'=>['tools'=>[]]]],200,['Content-Type'=>'application/json'])
            ->push('',202)
            ->push(['jsonrpc'=>'2.0','id'=>2,'result'=>['content'=>[['type'=>'text','text'=>'result']]]],200,['Content-Type'=>'application/json'])]);
        $a=$this->owner('a@example.com');$b=$this->owner('b@example.com');
        $c=McpConnection::create(['organization_id'=>$a->organization_id,'endpoint'=>'https://mcp.example.com/mcp','credential'=>'secret','tools'=>['names'=>['list_tasks']]]);
        $this->actingAs($a)->post('/mcp/'.$c->id.'/permissions',['tools'=>['list_tasks']])->assertForbidden();
        config(['fluxmcp.execution_enabled'=>true]);
        $this->post('/mcp/'.$c->id.'/request',['tool'=>'list_tasks','arguments'=>'{}'])->assertForbidden();
        $this->post('/mcp/'.$c->id.'/permissions',['tools'=>['unknown']])->assertUnprocessable();
        $this->post('/mcp/'.$c->id.'/permissions',['tools'=>['list_tasks']])->assertRedirect();
        $this->post('/mcp/'.$c->id.'/request',['tool'=>'list_tasks','arguments'=>'[]'])->assertUnprocessable();
        $this->post('/mcp/'.$c->id.'/request',['tool'=>'list_tasks','arguments'=>'{"limit":5}'])->assertRedirect();
        $run=McpRun::firstOrFail();
        $this->assertNotSame($run->arguments,$run->getRawOriginal('arguments'));
        Http::assertNothingSent();
        $this->actingAs($b)->post('/mcp/runs/'.$run->id.'/decide',['approve'=>1])->assertNotFound();
        $this->actingAs($a)->post('/mcp/runs/'.$run->id.'/decide',['approve'=>1])->assertRedirect();
        $this->assertSame('succeeded',$run->fresh()->status);
        $this->post('/mcp/runs/'.$run->id.'/decide',['approve'=>1])->assertConflict();
        Http::assertSentCount(3);
        Http::assertSent(fn($req)=>$req['method']==='tools/call'&&$req['params']['name']==='list_tasks');
    }
}
