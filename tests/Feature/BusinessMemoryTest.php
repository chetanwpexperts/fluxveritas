<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\BusinessDecision;
use App\Models\BusinessDecisionReview;
class BusinessMemoryTest extends TestCase {
    use RefreshDatabase;
    private function user(Organization $org,string $role,string $email): User{
        $u=new User(['name'=>$email,'email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    private function data(): array {return ['finding_key'=>'unverified_connections','title'=>'Verify sources','rationale'=>'Check current configuration','intended_outcome'=>'Successful sync'];}
    public function test_decision_retains_server_evidence_and_review_is_one_time(): void{
        Http::fake();
        $a=Organization::create(['name'=>'A','slug'=>'a']);$b=Organization::create(['name'=>'B','slug'=>'b']);
        $owner=$this->user($a,'owner','a@example.com');$member=$this->user($a,'admin','m@example.com');$other=$this->user($b,'owner','b@example.com');
        $c=ToolConnection::create(['organization_id'=>$a->id,'driver'=>'github','resource'=>'local/repo','credential'=>'private-secret']);
        $this->actingAs($owner)->post('/memory',$this->data()+['organization_id'=>$b->id,'evidence_snapshot'=>['forged'=>true]])->assertRedirect();
        $d=BusinessDecision::firstOrFail();
        $this->assertEquals($a->id,$d->organization_id);
        $this->assertSame('github — local/repo',$d->evidence_snapshot['finding']['records'][0]['label']);
        $this->assertArrayNotHasKey('url',$d->evidence_snapshot['finding']['records'][0]);
        $this->assertStringNotContainsString('local/repo',$d->getRawOriginal('evidence_snapshot'));
        $this->get('/memory/'.$d->id)->assertOk()->assertSee('local/repo')->assertDontSee('private-secret');
        $c->update(['last_synced_at'=>now()]);
        $this->post('/memory',$this->data())->assertStatus(422);
        $this->post('/memory/'.$d->id.'/review',['outcome'=>'achieved','notes'=>'Owner confirmed connection'])->assertRedirect();
        $this->assertNull(BusinessDecisionReview::firstOrFail()->evidence_snapshot['finding']);
        $this->assertNotNull($d->fresh()->evidence_snapshot['finding']);
        $this->post('/memory/'.$d->id.'/review',['outcome'=>'unknown','notes'=>'Duplicate'])->assertStatus(409);
        $this->assertDatabaseCount('business_decision_reviews',1);
        $this->actingAs($other)->get('/memory/'.$d->id)->assertNotFound();
        $this->post('/memory/'.$d->id.'/review',['outcome'=>'unknown','notes'=>'Other'])->assertNotFound();
        $this->get('/memory')->assertOk()->assertDontSee('Verify sources');
        $this->actingAs($member)->get('/memory')->assertForbidden();
        $this->get('/memory/'.$d->id)->assertForbidden();
        $this->post('/memory',$this->data())->assertForbidden();
        Http::assertNothingSent();
    }
}
