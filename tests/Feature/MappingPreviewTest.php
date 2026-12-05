<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
class MappingPreviewTest extends TestCase {
    use RefreshDatabase;
    private function user(string $role='owner'): User {
        $org=Organization::create(['name'=>$role,'slug'=>$role]);
        $u=new User(['name'=>$role,'email'=>$role.'@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role=$role;$u->is_active=true;$u->save();return $u;
    }
    private function fields(): array {
        return ['mode'=>'rest','items_path'=>'data.items','external_id'=>'order.id','kind'=>'type','occurred_at'=>'time'];
    }
    public function test_preview_uses_real_mapping_without_persistence_or_network(): void {
        Http::fake();
        $this->actingAs($this->user())->get('/mapping')->assertOk();
        $row=['order'=>['id'=>'demo-123'],'type'=>'order.created','time'=>'2026-12-05T12:00:00+02:00','private'=>'must-not-display'];
        $this->post('/mapping',$this->fields()+['sample'=>json_encode(['data'=>['items'=>[$row]]])])->assertOk()->assertSee('demo-123')->assertSee('2026-12-05T10:00:00+00:00')->assertDontSee('must-not-display');
        $this->post('/mapping',array_replace($this->fields(),['mode'=>'webhook','sample'=>json_encode($row)]))->assertOk()->assertSee('demo-123');
        $this->assertDatabaseCount('integration_events',0);
        $this->assertDatabaseCount('webhook_events',0);
        $this->assertDatabaseCount('tool_connections',0);
        Http::assertNothingSent();
    }
    public function test_preview_rejects_bad_payload_without_flashing_sample(): void {
        $this->actingAs($this->user());
        foreach(['secret-not-json',str_repeat('x',65537),json_encode(['data'=>['items'=>array_fill(0,101,[]) ]])] as $sample){
            $this->post('/mapping',$this->fields()+['sample'=>$sample])->assertStatus(422)->assertSessionMissing('_old_input.sample')->assertDontSee('secret-not-json');
        }
        $this->actingAs($this->user('viewer'))->post('/mapping',$this->fields()+['sample'=>'[]'])->assertForbidden();
    }
}
