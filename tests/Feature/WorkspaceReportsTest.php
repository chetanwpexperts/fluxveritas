<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Models\Organization;
use App\Models\User;
use App\Portal\WorkspaceReports;
class WorkspaceReportsTest extends TestCase {
    use RefreshDatabase;
    private function user(Organization $org,string $role,string $email): User{
        $u=new User(['name'=>$email,'email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_reports_and_exports_are_scoped_and_authorized(): void{
        $a=Organization::create(['name'=>'A','slug'=>'a']);$b=Organization::create(['name'=>'B','slug'=>'b']);
        $owner=$this->user($a,'owner','a@example.com');$viewer=$this->user($a,'viewer','v@example.com');
        $id=DB::table('projects')->insertGetId(['organization_id'=>$a->id,'name'=>'Local','status'=>'active']);
        DB::table('projects')->insert(['organization_id'=>$b->id,'name'=>'Foreign','status'=>'active']);
        $this->actingAs($owner)->get('/reports')->assertOk()->assertViewHas('report',fn($r)=>$r['rows'][0]===['Projects: active',1]);
        $csv=$this->get('/reports/export?type=projects')->assertOk()->assertDownload('fluxveritas-projects.csv')->streamedContent();
        $this->assertStringContainsString('"Projects: active",1',$csv);
        $this->actingAs($viewer)->get('/reports')->assertViewHas('report',fn($r)=>$r['rows'][0]===['Projects: active',0]);
        $this->get('/reports/export?type=operations')->assertForbidden();
        DB::table('project_members')->insert(['project_id'=>$id,'user_id'=>$viewer->id]);
        $this->get('/reports')->assertViewHas('report',fn($r)=>$r['rows'][0]===['Projects: active',1]);
        $this->assertSame("'=1+1",WorkspaceReports::csvCell('=1+1'));
    }
    public function test_dashboard_preferences_are_session_and_user_scoped(): void{
        $a=Organization::create(['name'=>'A','slug'=>'a']);
        $owner=$this->user($a,'owner','a@example.com');$viewer=$this->user($a,'viewer','v@example.com');
        $this->actingAs($owner)->post('/dashboard/preferences',['sections'=>['activity'],'days'=>30])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk()->assertDontSee('Latest failed synchronizations')->assertViewHas('command',fn($c)=>count($c['activity']['trend'])===30);
        $this->actingAs($viewer)->get('/dashboard')->assertOk()->assertViewHas('display',fn($d)=>$d['days']===7);
        $this->post('/dashboard/preferences',['sections'=>['operations'],'days'=>7])->assertRedirect();
        $this->get('/dashboard')->assertViewHas('display',fn($d)=>$d['sections']===[]);
        $this->post('/dashboard/preferences/reset')->assertRedirect();
        $this->get('/dashboard')->assertViewHas('display',fn($d)=>in_array('projects',$d['sections'],true));
    }
}
