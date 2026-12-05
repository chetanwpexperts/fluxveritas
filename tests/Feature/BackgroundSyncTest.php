<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Http;
use App\Jobs\SyncToolConnection;
use App\FluxConnect\SyncEngine;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\SyncRun;
class BackgroundSyncTest extends TestCase {
    use RefreshDatabase;
    private function owner(): User {
        $org=Organization::create(['name'=>'Example','slug'=>'example']);
        $u=new User(['name'=>'Owner','email'=>'owner@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();return $u;
    }
    public function test_queue_deduplicates_active_runs_and_allows_manual_retry(): void {
        Queue::fake(); Http::fake(['https://api.github.com/*'=>Http::response([],403)]);
        $u=$this->owner();
        $this->actingAs($u)->post('/integrations',['resource'=>'example/project','credential'=>'secret-token']);
        $c=ToolConnection::firstOrFail();
        $this->post('/integrations/'.$c->id.'/sync')->assertRedirect();
        $this->post('/integrations/'.$c->id.'/sync')->assertRedirect();
        Queue::assertPushed(SyncToolConnection::class,1);
        Http::assertNothingSent();
        $run=SyncRun::firstOrFail();
        $this->assertSame('queued',$run->status);
        $job=new SyncToolConnection($u->organization_id,$c->id,$run->id);
        $job->handle(app(SyncEngine::class));
        $job->handle(app(SyncEngine::class));
        Http::assertSentCount(1);
        $this->assertSame('failed',$run->fresh()->status);
        $this->post('/integrations/'.$c->id.'/sync')->assertRedirect();
        Queue::assertPushed(SyncToolConnection::class,2);
        $this->assertDatabaseCount('sync_runs',2);
    }
}
