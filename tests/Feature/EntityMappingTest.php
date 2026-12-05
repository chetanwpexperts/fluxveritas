<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\IntegrationEvent;
use App\Models\WebhookSource;
use App\Models\WebhookEvent;
class EntityMappingTest extends TestCase {
    use RefreshDatabase;
    private function user(Organization $org,string $role,string $email): User{
        $u=new User(['name'=>$email,'email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_explicit_cross_source_links_and_isolation(): void{
        Http::fake();
        $a=Organization::create(['name'=>'A','slug'=>'a']);$b=Organization::create(['name'=>'B','slug'=>'b']);
        $owner=$this->user($a,'owner','a@example.com');$other=$this->user($b,'owner','b@example.com');$viewer=$this->user($a,'viewer','v@example.com');
        $c=ToolConnection::create(['organization_id'=>$a->id,'driver'=>'github','resource'=>'local/repo','credential'=>'private-credential']);
        $foreign=ToolConnection::create(['organization_id'=>$b->id,'driver'=>'github','resource'=>'foreign/repo','credential'=>'secret']);
        $event=IntegrationEvent::create(['tool_connection_id'=>$c->id,'external_id'=>'local-commit','kind'=>'commit','occurred_at'=>now(),'metadata'=>['private'=>'raw-secret']]);
        $s=WebhookSource::create(['organization_id'=>$a->id,'name'=>'Local webhook','public_id'=>(string)Str::uuid(),'secret'=>'webhook-secret','mapping'=>[]]);
        $w=WebhookEvent::create(['webhook_source_id'=>$s->id,'external_id'=>'local-order','kind'=>'created','occurred_at'=>now()]);
        $this->actingAs($owner)->post('/entities',['name'=>'Customer A','type'=>'customer','organization_id'=>$b->id])->assertRedirect();
        $id=DB::table('business_entities')->where('organization_id',$a->id)->value('id');
        $this->get('/entities/'.$id.'?record_type=connection')->assertOk()->assertSee('local/repo')->assertDontSee('foreign/repo')->assertDontSee('private-credential');
        $data=['record_type'=>'poll_event','record_id'=>$event->id,'relationship'=>'evidence_for','confirm'=>1];
        $this->post('/entities/'.$id.'/links',array_replace($data,['confirm'=>0]))->assertSessionHasErrors('confirm');
        $this->post('/entities/'.$id.'/links',array_replace($data,['record_type'=>'connection','record_id'=>$foreign->id]))->assertNotFound();
        $this->post('/entities/'.$id.'/links',$data)->assertRedirect();
        $this->post('/entities/'.$id.'/links',$data)->assertStatus(409);
        $this->post('/entities/'.$id.'/links',array_replace($data,['record_type'=>'webhook_event','record_id'=>$w->id]))->assertRedirect();
        $this->get('/entities/'.$id)->assertOk()->assertSee('local-commit')->assertSee('local-order')->assertDontSee('raw-secret')->assertDontSee('webhook-secret');
        $event->delete();
        $this->get('/entities/'.$id)->assertSee('Source record unavailable')->assertSee('local-commit');
        $link=DB::table('business_entity_links')->where('record_type','webhook_event')->value('id');
        $this->actingAs($other)->get('/entities/'.$id)->assertNotFound();
        $this->delete('/entities/'.$id.'/links/'.$link)->assertNotFound();
        $this->actingAs($viewer)->get('/entities')->assertForbidden();
        $this->actingAs($owner)->delete('/entities/'.$id.'/links/'.$link)->assertRedirect();
        $this->assertDatabaseCount('business_entity_links',1);
        $this->assertDatabaseHas('webhook_events',['id'=>$w->id]);
        Http::assertNothingSent();
    }
}
