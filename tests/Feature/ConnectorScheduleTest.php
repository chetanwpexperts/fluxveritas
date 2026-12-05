<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\IntegrationEvent;
use App\Models\SyncRun;
use App\FluxConnect\ScheduleEngine;
use App\FluxConnect\SyncDispatcher;
use App\Jobs\SyncToolConnection;
class ConnectorScheduleTest extends TestCase {
    use RefreshDatabase;
    private function owner(string $email='owner@example.com'): User {
        $org=Organization::create(['name'=>$email,'slug'=>$email]);
        $u=new User(['name'=>'Owner','email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();return $u;
    }
    public function test_gitlab_import_and_default_opt_out(): void {
        Http::fake(['https://gitlab.com/api/v4/projects/123/repository/commits*'=>Http::response([['id'=>str_repeat('b',40),'committed_date'=>'2026-12-01T00:00:00Z','message'=>'private']])]);
        $u=$this->owner();
        $this->actingAs($u)->post('/integrations',['driver'=>'gitlab','resource'=>'123','credential'=>'token'])->assertRedirect();
        $c=ToolConnection::firstOrFail();
        $this->assertFalse($c->auto_sync);
        $this->post('/integrations/'.$c->id.'/sync')->assertRedirect();
        $this->assertSame(['project_id'=>'123'],IntegrationEvent::firstOrFail()->metadata);
        Http::assertSentCount(1);
    }
    public function test_schedule_is_opt_in_bounded_and_recoverable(): void {
        Queue::fake();
        $u=$this->owner(); $other=$this->owner('other@example.com');
        $this->actingAs($u)->post('/integrations',['resource'=>'example/project','credential'=>'token']);
        $c=ToolConnection::firstOrFail();
        $this->actingAs($other)->post('/integrations/'.$c->id.'/schedule',['auto_sync'=>1])->assertNotFound();
        $this->actingAs($u)->post('/integrations/'.$c->id.'/schedule',['auto_sync'=>1])->assertRedirect();
        $c->update(['next_sync_at'=>now()->subMinute()]);
        $engine=app(ScheduleEngine::class); $dispatcher=app(SyncDispatcher::class);
        $this->assertSame(1,$engine->dispatchDue($dispatcher));
        $this->assertSame(0,$engine->dispatchDue($dispatcher));
        Queue::assertPushed(SyncToolConnection::class,1);
        $run=SyncRun::firstOrFail();
        $run->update(['status'=>'running','started_at'=>now()->subMinutes(11)]);
        $this->assertSame(1,$engine->recover());
        $this->assertSame('stale_worker',$run->fresh()->error_code);
        $this->post('/integrations/'.$c->id.'/schedule',['auto_sync'=>0])->assertRedirect();
        $this->assertFalse($c->fresh()->auto_sync);
        $this->assertSame(0,$engine->dispatchDue($dispatcher));
    }
}
