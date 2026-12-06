<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Models\Organization;
use App\Models\User;
class DashboardDesignTest extends TestCase {
    use RefreshDatabase;
    private function user(Organization $org,string $role,string $email): User{
        $u=new User(['name'=>$email,'email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_dashboard_metrics_and_navigation_are_role_scoped(): void{
        $a=Organization::create(['name'=>'A','slug'=>'a']);$b=Organization::create(['name'=>'B','slug'=>'b']);
        $owner=$this->user($a,'owner','owner@example.com');$member=$this->user($a,'viewer','viewer@example.com');
        $id=DB::table('projects')->insertGetId(['organization_id'=>$a->id,'name'=>'A project','status'=>'active']);
        DB::table('projects')->insert(['organization_id'=>$b->id,'name'=>'B project','status'=>'active']);
        $this->actingAs($owner)->get('/dashboard')->assertOk()->assertSee('Workspace navigation')->assertDontSee('FluxConnect')->assertDontSee('FluxAI')->assertDontSee('FluxMCP')->assertSee('AI Summaries')->assertSee('MCP Integrations')->assertSee('Open alerts')->assertSee('AI settings')->assertViewHas('metrics',fn($m)=>$m[0]['value']===1);
        $this->actingAs($member)->get('/dashboard')->assertOk()->assertDontSee('AI settings')->assertDontSee('Open alerts')->assertViewHas('metrics',fn($m)=>$m[0]['value']===0);
        DB::table('project_members')->insert(['project_id'=>$id,'user_id'=>$member->id]);
        $this->get('/dashboard')->assertOk()->assertViewHas('metrics',fn($m)=>$m[0]['value']===1);
        $this->get('/settings/ai')->assertForbidden();
    }
}
