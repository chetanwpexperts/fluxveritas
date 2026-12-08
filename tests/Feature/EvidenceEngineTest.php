<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\SyncRun;
use App\Models\IntegrationEvent;
class EvidenceEngineTest extends TestCase {
    use RefreshDatabase;
    private function user(Organization $org,string $role,string $email): User{
        $u=new User(['name'=>$email,'email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_findings_are_scoped_to_access_and_latest_runs(): void{
        Http::fake();
        $a=Organization::create(['name'=>'A','slug'=>'a']);$b=Organization::create(['name'=>'B','slug'=>'b']);
        $owner=$this->user($a,'owner','a@example.com');$member=$this->user($a,'member','m@example.com');
        $foreign=$this->user($b,'owner','b@example.com');
        foreach([[$a,'local/repo'],[$b,'foreign/private']] as [$org,$resource]){
            $c=ToolConnection::create(['organization_id'=>$org->id,'driver'=>'github','resource'=>$resource,'credential'=>'secret-credential']);
            SyncRun::create(['tool_connection_id'=>$c->id,'status'=>'failed']);
        }
        $this->actingAs($owner)->post('/projects',['name'=>'Local project'])->assertRedirect();
        $id=DB::table('projects')->where('organization_id',$a->id)->value('id');
        $this->post('/projects/'.$id.'/members',['user_id'=>$member->id,'add'=>1])->assertRedirect();
        $this->post('/projects/'.$id.'/tasks',['title'=>'Overdue local task','assigned_to'=>$member->id,'due_date'=>now()->utc()->subDay()->toDateString()])->assertRedirect();
        $this->get('/evidence')->assertOk()->assertSee('Overdue local task')->assertSee('local/repo')->assertDontSee('foreign/private')->assertDontSee('secret-credential');
        $c=ToolConnection::where('organization_id',$a->id)->firstOrFail();
        SyncRun::create(['tool_connection_id'=>$c->id,'status'=>'succeeded']);
        $this->get('/evidence')->assertDontSee('Review failed integrations');
        $this->actingAs($member)->get('/evidence')->assertOk()->assertSee('Overdue local task')->assertDontSee('local/repo');
        DB::table('projects')->where('id',$id)->update(['status'=>'archived']);
        $this->get('/evidence')->assertDontSee('Overdue local task');
        $this->actingAs($foreign)->get('/evidence')->assertOk()->assertSee('foreign/private')->assertDontSee('Overdue local task')->assertDontSee('local/repo');
        $engine=app(\App\Portal\EvidenceEngine::class);
        $local=$engine->scan($owner);
        $other=$engine->scan($foreign);
        $aRecord=collect($local['findings'])->firstWhere('key','unverified_connections')['records'][0]['provenance'];
        $bRecord=collect($other['findings'])->firstWhere('key','unverified_connections')['records'][0]['provenance'];
        $this->assertNotSame($aRecord['evidence_id'],$bRecord['evidence_id']);
        $this->assertSame('not_independently_verified',$aRecord['verification']);
        $this->actingAs($owner)->get('/evidence')->assertOk()->assertSee($aRecord['evidence_id'])->assertDontSee($bRecord['evidence_id']);
        Http::assertNothingSent();
    }
    public function test_activity_comparison_uses_complete_days_and_permission(): void{
        $this->freezeTime();
        $org=Organization::create(['name'=>'A','slug'=>'a']);
        $owner=$this->user($org,'owner','a@example.com');$employee=$this->user($org,'employee','e@example.com');
        $c=ToolConnection::create(['organization_id'=>$org->id,'driver'=>'github','resource'=>'local/repo','credential'=>'secret']);
        foreach(range(1,10) as $i){
            IntegrationEvent::create(['tool_connection_id'=>$c->id,'external_id'=>'prior-'.$i,'kind'=>'commit','occurred_at'=>now()->utc()->startOfDay()->subDays(8),'metadata'=>[]]);
            IntegrationEvent::create(['tool_connection_id'=>$c->id,'external_id'=>'today-'.$i,'kind'=>'commit','occurred_at'=>now()->utc()->startOfDay(),'metadata'=>[]]);
        }
        $this->actingAs($owner)->get('/evidence')->assertOk()->assertSee('Observed activity has decreased')->assertSee('10 observed events')->assertSee('0 observed events');
        $this->actingAs($employee)->get('/evidence')->assertOk()->assertDontSee('Observed activity has decreased');
    }
}
