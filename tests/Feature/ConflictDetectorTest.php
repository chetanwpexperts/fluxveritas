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
use App\Portal\EntityMapping;
use App\Portal\ConflictDetector;
class ConflictDetectorTest extends TestCase {
    use RefreshDatabase;
    private function user(string $slug,string $role='owner'): User{
        $org=Organization::create(['name'=>$slug,'slug'=>$slug]);
        $u=new User(['name'=>$slug,'email'=>$slug.'@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    public function test_comparison_requires_explicit_namespace_and_is_scoped(): void{
        Http::fake();$owner=$this->user('a');$other=$this->user('b');$viewer=$this->user('v','viewer');
        $c=ToolConnection::create(['organization_id'=>$owner->organization_id,'driver'=>'github','resource'=>'local/repo','credential'=>'private-secret']);
        $s=WebhookSource::create(['organization_id'=>$owner->organization_id,'name'=>'Local webhook','public_id'=>(string)Str::uuid(),'secret'=>'webhook-secret','mapping'=>[]]);
        $e=IntegrationEvent::create(['tool_connection_id'=>$c->id,'external_id'=>'shared-1','kind'=>'commit','occurred_at'=>now()->utc()->subHour(),'metadata'=>[]]);
        $w=WebhookEvent::create(['webhook_source_id'=>$s->id,'external_id'=>'shared-1','kind'=>'created','occurred_at'=>now()->utc()]);
        $mapping=app(EntityMapping::class);$id=$mapping->create($owner,['name'=>'Example','type'=>'process']);
        foreach([['connection',$c->id],['webhook_source',$s->id],['poll_event',$e->id],['webhook_event',$w->id]] as [$type,$rid]){
            $mapping->link($owner,$id,['record_type'=>$type,'record_id'=>$rid,'relationship'=>'related_to']);
        }
        $this->actingAs($owner)->get('/conflicts/'.$id)->assertOk()->assertDontSee('Same asserted event ID');
        $data=['left_type'=>'connection','left_id'=>$c->id,'right_type'=>'webhook_source','right_id'=>$s->id,'confirm'=>1];
        $this->post('/conflicts/'.$id.'/comparisons',array_replace($data,['confirm'=>0]))->assertSessionHasErrors('confirm');
        $this->post('/conflicts/'.$id.'/comparisons',$data)->assertRedirect();
        $this->post('/conflicts/'.$id.'/comparisons',['left_type'=>'webhook_source','left_id'=>$s->id,'right_type'=>'connection','right_id'=>$c->id,'confirm'=>1])->assertStatus(409);
        $this->get('/conflicts/'.$id)->assertOk()->assertSee('Same asserted event ID has different kinds')->assertSee('Same asserted event ID has different timestamps')->assertDontSee('private-secret')->assertDontSee('webhook-secret');
        $e->update(['kind'=>'created','occurred_at'=>$w->occurred_at]);
        $this->get('/conflicts/'.$id)->assertDontSee('Same asserted event ID');
        $e->delete();
        $this->get('/conflicts/'.$id)->assertSee('Linked source record unavailable')->assertSee('No matching linked events');
        $link=DB::table('business_entity_links')->where('business_entity_id',$id)->where('record_type','connection')->value('id');
        $mapping->unlink($owner,$id,$link);
        $this->get('/conflicts/'.$id)->assertSee('Comparison source no longer linked');
        $pair=DB::table('entity_source_comparisons')->value('id');
        $this->actingAs($other)->get('/conflicts/'.$id)->assertNotFound();
        $this->post('/conflicts/'.$id.'/comparisons',$data)->assertNotFound();
        $this->delete('/conflicts/'.$id.'/comparisons/'.$pair)->assertNotFound();
        $this->actingAs($viewer)->get('/conflicts')->assertForbidden();
        $this->actingAs($owner)->delete('/conflicts/'.$id.'/comparisons/'.$pair)->assertRedirect();
        $this->assertDatabaseCount('entity_source_comparisons',0);
        Http::assertNothingSent();
    }
}
