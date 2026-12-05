<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\IntegrationEvent;
use App\Models\WebhookSource;
use App\Models\WebhookEvent;
use App\FluxIntelligence\EventFeed;
use Illuminate\Support\Str;
class IntelligenceTest extends TestCase {
    use RefreshDatabase;
    private function owner(string $email): User {
        $org=Organization::create(['name'=>$email,'slug'=>$email]);
        $u=new User(['name'=>'Owner','email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();return $u;
    }
    private function records(User $u,string $name): ToolConnection {
        $c=ToolConnection::create(['organization_id'=>$u->organization_id,'driver'=>'github','resource'=>$name,'credential'=>'secret']);
        IntegrationEvent::create(['tool_connection_id'=>$c->id,'external_id'=>'one','kind'=>'commit','occurred_at'=>now()->subDay(),'metadata'=>[]]);
        IntegrationEvent::create(['tool_connection_id'=>$c->id,'external_id'=>'old','kind'=>'old.event','occurred_at'=>now()->subDays(100),'metadata'=>[]]);
        $s=WebhookSource::create(['organization_id'=>$u->organization_id,'public_id'=>(string)Str::uuid(),'name'=>$name.' webhook','secret'=>'secret','mapping'=>[]]);
        WebhookEvent::create(['webhook_source_id'=>$s->id,'external_id'=>'one','kind'=>'task.done','occurred_at'=>now()->subHour()]);
        return $c;
    }
    public function test_unified_feed_is_tenant_scoped_and_real(): void {
        Http::fake();
        $a=$this->owner('a@example.com');$b=$this->owner('b@example.com');
        $c=$this->records($a,'alpha/project');$this->records($b,'private/project');
        $feed=app(EventFeed::class);
        $this->assertSame(2,$feed->summary($a->organization_id,7)['total']);
        $this->actingAs($a)->get('/intelligence?days=7')->assertOk()->assertSee('alpha/project')->assertSee('task.done')->assertDontSee('private/project')->assertDontSee('old.event');
        $this->get('/intelligence?days=7&source=github')->assertOk()->assertDontSee('alpha/project webhook');
        $c->delete();
        $this->assertSame(1,$feed->summary($a->organization_id,7)['total']);
        $a->role='employee';$a->save();
        $this->actingAs($a)->get('/intelligence')->assertForbidden();
        Http::assertNothingSent();
    }
}
