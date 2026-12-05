<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
class MarketplaceTest extends TestCase {
    use RefreshDatabase;
    private function user(string $slug,string $role='owner'): User{
        $org=Organization::create(['name'=>$slug,'slug'=>$slug]);
        $u=new User(['name'=>$slug,'email'=>$slug.'@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_catalog_search_availability_and_tenant_counts(): void{
        config(['fluxconnect.rest_hosts'=>[],'fluxmcp.hosts'=>[]]);
        $a=$this->user('a');$b=$this->user('b');
        ToolConnection::create(['organization_id'=>$b->organization_id,'driver'=>'github','resource'=>'private/repo','credential'=>'private-token']);
        $this->actingAs($a)->get('/marketplace?q=github')->assertOk()->assertDontSee('private/repo')->assertDontSee('private-token')->assertViewHas('entries',fn($e)=>$e->count()===1&&$e[0]['count']===0);
        $this->actingAs($b)->get('/marketplace?q=github')->assertViewHas('entries',fn($e)=>$e[0]['count']===1);
        $this->get('/marketplace?status=restricted')->assertViewHas('entries',fn($e)=>$e->pluck('id')->all()===['rest','mcp']);
        $this->get('/marketplace?q=Slack')->assertViewHas('entries',fn($e)=>$e[0]['route']===null&&$e[0]['status']==='planned');
        $this->get('/marketplace?category=Development')->assertViewHas('entries',fn($e)=>$e->count()===2);
        $this->get('/marketplace?q=notfound')->assertSee('No matching integrations');
        $this->get('/integrations?driver=gitlab')->assertOk()->assertSee('value="gitlab" selected',false);
    }
    public function test_catalog_requires_owner(): void{
        $this->get('/marketplace')->assertRedirect('/login');
        $this->actingAs($this->user('viewer','viewer'))->get('/marketplace')->assertForbidden();
    }
}
