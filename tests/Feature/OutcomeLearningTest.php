<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\BusinessDecision;
use App\Models\BusinessDecisionReview;
use App\Models\ToolConnection;
use App\Portal\OutcomeLearning;
class OutcomeLearningTest extends TestCase {
    use RefreshDatabase;
    private function user(string $slug,string $role='owner'): User {
        $org=Organization::create(['name'=>$slug,'slug'=>$slug]);
        $u=new User(['name'=>$slug,'email'=>$slug.'@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    private function review(User $u,string $key,string $outcome,int $before,?int $after): void {
        $snapshot=fn(?int $count)=>['schema'=>1,'generated_at'=>now()->utc()->toIso8601String(),'finding'=>$count===null?null:['key'=>$key,'source'=>'test','count'=>$count]];
        $d=BusinessDecision::create(['organization_id'=>$u->organization_id,'created_by'=>$u->id,'title'=>'Private decision','rationale'=>'Test','intended_outcome'=>'Test','finding_key'=>$key,'evidence_snapshot'=>$snapshot($before),'captured_at'=>now()->subDay(),'status'=>'reviewed']);
        BusinessDecisionReview::create(['business_decision_id'=>$d->id,'reviewed_by'=>$u->id,'outcome'=>$outcome,'notes'=>'Private notes','evidence_snapshot'=>$snapshot($after),'captured_at'=>now(),'created_at'=>now()]);
    }
    public function test_outcomes_are_separate_from_evidence_and_scoped(): void {
        Http::fake();$a=$this->user('a');$b=$this->user('b');$viewer=$this->user('v','viewer');
        $this->review($a,'unverified_connections','achieved',4,2);
        $this->review($a,'unverified_connections','partial',2,2);
        $this->review($a,'unverified_connections','not_achieved',1,3);
        $this->review($a,'unverified_connections','unknown',1,null);
        $this->review($a,'activity_drop','achieved',2,1);
        $this->review($b,'unverified_connections','achieved',9,1);
        $summary=app(OutcomeLearning::class)->summarize($a);
        $g=$summary['groups']['unverified_connections'];
        $this->assertSame(5,$summary['reviewed']);
        $this->assertSame(3,$g['known_outcomes']);$this->assertSame(33.3,$g['achieved_share']);
        foreach(['lower','same','higher','not_comparable','no_longer_matched'] as $key){$this->assertSame(1,$g[$key]);}
        $this->assertSame(1,$summary['groups']['activity_drop']['not_comparable']);
        $this->actingAs($a)->get('/learning')->assertOk()->assertSee('Limited review history')->assertDontSee('Private notes');
        ToolConnection::create(['organization_id'=>$a->organization_id,'driver'=>'github','resource'=>'local/repo','credential'=>'secret']);
        $this->get('/decisions')->assertOk()->assertSee('Historical context:')->assertViewHas('analysis',fn($x)=>collect($x['items'])->firstWhere('finding_key','unverified_connections')['history']['reviewed']===4);
        $this->actingAs($b)->get('/learning')->assertOk()->assertViewHas('summary',fn($s)=>$s['reviewed']===1);
        $this->actingAs($viewer)->get('/learning')->assertForbidden();
        Http::assertNothingSent();
    }
    public function test_no_history_and_unknown_only_do_not_invent_success(): void {
        $u=$this->user('a');$this->actingAs($u)->get('/learning')->assertOk()->assertSee('No reviewed decisions yet');
        for($i=0;$i<5;$i++){$this->review($u,'overdue_tasks','unknown',3,null);}
        $g=app(OutcomeLearning::class)->summarize($u)['groups']['overdue_tasks'];
        $this->assertNull($g['achieved_share']);$this->assertSame(5,$g['no_longer_matched']);$this->assertStringContainsString('Limited review history',$g['guidance']);
    }
}
