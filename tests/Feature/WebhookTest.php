<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\Organization;
use App\Models\User;
use App\Models\WebhookSource;
use App\Models\WebhookEvent;
class WebhookTest extends TestCase {
    use RefreshDatabase;
    private function owner(string $email): User {
        $org=Organization::create(['name'=>$email,'slug'=>$email]);
        $u=new User(['name'=>'Owner','email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();return $u;
    }
    private function send(WebhookSource $s,string $body,int $timestamp,?string $secret=null){
        return $this->call('POST','/api/fluxconnect/webhooks/'.$s->public_id,[],[],[],[
            'CONTENT_TYPE'=>'application/json','HTTP_X_FLUX_TIMESTAMP'=>(string)$timestamp,
            'HTTP_X_FLUX_SIGNATURE'=>hash_hmac('sha256',$timestamp.'.'.$body,$secret??$s->secret)
        ],$body);
    }
    public function test_signed_mapped_events_and_replay_protection(): void {
        $a=$this->owner('a@example.com');$b=$this->owner('b@example.com');
        $this->actingAs($a)->post('/integrations/webhooks',['name'=>'Custom','external_id'=>'event.id','kind'=>'event.type','occurred_at'=>'event.time'])->assertOk();
        $s=WebhookSource::firstOrFail();
        $this->assertNotSame($s->secret,$s->getRawOriginal('secret'));
        $body=json_encode(['event'=>['id'=>'evt-1','type'=>'task.created','time'=>'2026-12-01T00:00:00Z'],'private'=>'not retained']);
        $this->send($s,$body,now()->timestamp,'wrong')->assertUnauthorized();
        $this->send($s,$body,now()->timestamp-301)->assertUnauthorized();
        $this->send($s,$body,now()->timestamp)->assertCreated();
        $this->send($s,$body,now()->timestamp)->assertOk()->assertJson(['duplicate'=>true]);
        $this->assertDatabaseCount('webhook_events',1);
        $this->assertSame('task.created',WebhookEvent::firstOrFail()->kind);
        $this->actingAs($b)->get('/integrations/webhooks')->assertDontSee('Custom');
        $this->post('/integrations/webhooks/'.$s->id.'/rotate')->assertNotFound();
        $this->delete('/integrations/webhooks/'.$s->id)->assertNotFound();
        $this->actingAs($a)->post('/integrations/webhooks/'.$s->id.'/rotate')->assertOk();
        $this->send($s,$body,now()->timestamp)->assertUnauthorized();
        $this->delete('/integrations/webhooks/'.$s->id)->assertRedirect();
        $this->assertDatabaseCount('webhook_events',0);
    }
}
