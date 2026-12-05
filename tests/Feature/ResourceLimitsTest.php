<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\SyncRun;
use App\Models\WebhookSource;
use App\Portal\SyncHistoryRetention;
class ResourceLimitsTest extends TestCase {
    use RefreshDatabase;
    private function owner(string $name): User {
        $org=Organization::create(['name'=>$name,'slug'=>$name]);
        $u=new User(['name'=>$name,'email'=>$name.'@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();return $u;
    }
    public function test_connection_quota_allows_updates_and_is_tenant_scoped(): void {
        config(['portal_resources.connections'=>1]);
        $a=$this->owner('a');$b=$this->owner('b');
        $this->actingAs($a)->post('/integrations',['resource'=>'example/a','credential'=>'secret'])->assertRedirect();
        $this->post('/integrations',['resource'=>'example/b','credential'=>'secret'])->assertStatus(429);
        $this->post('/integrations',['resource'=>'example/a','credential'=>'new-secret'])->assertRedirect();
        $this->actingAs($b)->post('/integrations',['resource'=>'example/b','credential'=>'secret'])->assertRedirect();
        $this->assertDatabaseCount('tool_connections',2);
    }
    public function test_polling_quota_is_atomic_and_daily_limit_rejects_new_runs(): void {
        config(['portal_resources.events'=>1,'portal_resources.daily_syncs'=>2]);
        Http::fake(['https://api.github.com/*'=>Http::response([['sha'=>str_repeat('a',40),'commit'=>['committer'=>['date'=>'2026-12-01T00:00:00Z']]],['sha'=>str_repeat('b',40),'commit'=>['committer'=>['date'=>'2026-12-01T00:00:00Z']]]])]);
        $a=$this->owner('a');$this->actingAs($a)->post('/integrations',['resource'=>'example/a','credential'=>'secret']);
        $c=ToolConnection::firstOrFail();
        $this->post('/integrations/'.$c->id.'/sync')->assertRedirect();
        $this->assertDatabaseCount('integration_events',0);
        $this->assertDatabaseHas('sync_runs',['error_code'=>'event_quota']);
        $this->post('/integrations/'.$c->id.'/sync')->assertRedirect();
        $this->post('/integrations/'.$c->id.'/sync')->assertStatus(429);
        $this->assertDatabaseCount('sync_runs',2);
    }
    public function test_webhook_duplicates_at_quota_and_new_event_rejection(): void {
        config(['portal_resources.events'=>1,'portal_resources.webhook_sources'=>1]);
        $a=$this->owner('a');$this->actingAs($a)->post('/integrations/webhooks',['name'=>'Source','external_id'=>'id','kind'=>'kind','occurred_at'=>'at'])->assertOk();
        $this->post('/integrations/webhooks',['name'=>'Another','external_id'=>'id','kind'=>'kind','occurred_at'=>'at'])->assertStatus(429);
        $s=WebhookSource::firstOrFail();
        $send=function($id)use($s){$body=json_encode(['id'=>$id,'kind'=>'created','at'=>'2026-12-01T00:00:00Z']);$ts=now()->timestamp;
            return $this->call('POST','/api/fluxconnect/webhooks/'.$s->public_id,[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_X_FLUX_TIMESTAMP'=>(string)$ts,'HTTP_X_FLUX_SIGNATURE'=>hash_hmac('sha256',$ts.'.'.$body,$s->secret)],$body);};
        $send('one')->assertCreated();$send('one')->assertOk()->assertJson(['duplicate'=>true]);$send('two')->assertStatus(429);
        $this->assertDatabaseCount('webhook_events',1);
    }
    public function test_retention_preview_and_apply_preserve_latest_active_and_foreign_rows(): void {
        $a=$this->owner('a');$b=$this->owner('b');
        $c=ToolConnection::create(['organization_id'=>$a->organization_id,'driver'=>'github','resource'=>'example/a','credential'=>'secret']);
        $d=ToolConnection::create(['organization_id'=>$b->organization_id,'driver'=>'github','resource'=>'example/b','credential'=>'secret']);
        $old=SyncRun::create(['tool_connection_id'=>$c->id,'status'=>'failed','finished_at'=>now()->subDays(100)]);
        $active=SyncRun::create(['tool_connection_id'=>$c->id,'status'=>'running']);
        $latest=SyncRun::create(['tool_connection_id'=>$c->id,'status'=>'succeeded','finished_at'=>now()->subDays(100)]);
        $foreign=SyncRun::create(['tool_connection_id'=>$d->id,'status'=>'failed','finished_at'=>now()->subDays(100)]);
        $retention=app(SyncHistoryRetention::class);
        $this->assertSame(1,$retention->run($a->organization_id));
        $this->assertDatabaseCount('sync_runs',4);
        $this->assertSame(1,$retention->run($a->organization_id,true));
        $this->assertDatabaseMissing('sync_runs',['id'=>$old->id]);
        foreach([$active,$latest,$foreign] as $run){$this->assertDatabaseHas('sync_runs',['id'=>$run->id]);}
    }
}
