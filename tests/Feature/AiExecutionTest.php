<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use App\Models\Organization;
use App\Models\User;
use App\Models\IntegrationConnection;
use App\Models\AiRun;
use App\Models\ToolConnection;
use App\Models\IntegrationEvent;
class AiExecutionTest extends TestCase {
    use RefreshDatabase;
    private function owner(string $email): User {
        $org=Organization::create(['name'=>$email,'slug'=>$email]);
        $u=new User(['name'=>'Owner','email'=>$email,'password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();return $u;
    }
    public function test_consent_credentials_isolation_and_request_cap(): void {
        Http::fake(['https://api.openai.com/*'=>Http::response(['choices'=>[['message'=>['content'=>'Observed records summary']]],'usage'=>['prompt_tokens'=>30,'completion_tokens'=>8]])]);
        $a=$this->owner('a@example.com');$b=$this->owner('b@example.com');
        $payload=['provider'=>'openai','days'=>7,'consent'=>1];
        $this->actingAs($a)->post('/ai/generate',$payload)->assertUnprocessable();
        IntegrationConnection::create(['organization_id'=>$a->organization_id,'provider'=>'openai','model'=>'example','credential'=>'tenant-a-key','enabled'=>true]);
        $c=ToolConnection::create(['organization_id'=>$a->organization_id,'driver'=>'github','resource'=>'private-repository','credential'=>'private-token']);
        IntegrationEvent::create(['tool_connection_id'=>$c->id,'external_id'=>'private-id','kind'=>'private-kind','occurred_at'=>now(),'metadata'=>[]]);
        $this->post('/ai/generate',['provider'=>'openai','days'=>7])->assertSessionHasErrors('consent');
        $this->actingAs($b)->post('/ai/generate',$payload)->assertUnprocessable();
        Http::assertNothingSent();
        $this->actingAs($a)->post('/ai/limit',['daily_limit'=>2])->assertRedirect();
        $this->post('/ai/generate',$payload)->assertRedirect();
        Http::assertSent(function($request){
            $prompt=$request['messages'][0]['content'];
            return $request->hasHeader('Authorization','Bearer tenant-a-key')&&str_contains($prompt,'"observed_records":1')&&!str_contains($prompt,'private-');
        });
        $run=AiRun::firstOrFail();
        $this->assertSame('succeeded',$run->status);
        $this->assertNotSame($run->result,$run->getRawOriginal('result'));
        $this->actingAs($b)->get('/ai')->assertOk()->assertDontSee('Observed records summary');
        $this->delete('/ai/runs/'.$run->id)->assertNotFound();
        $this->actingAs($a)->delete('/ai/runs/'.$run->id)->assertRedirect();
        $this->post('/settings/ai/openai/test')->assertRedirect();
        $this->post('/ai/generate',$payload)->assertTooManyRequests();
        $this->assertDatabaseCount('ai_runs',2);
        Http::assertSentCount(2);
    }
    public function test_failed_attempt_is_counted_without_provider_error_details(): void {
        Http::fake(['https://api.anthropic.com/*'=>Http::response(['error'=>'private provider details'],401)]);
        $a=$this->owner('a@example.com');
        IntegrationConnection::create(['organization_id'=>$a->organization_id,'provider'=>'anthropic','model'=>'example','credential'=>'secret','enabled'=>true]);
        $this->actingAs($a)->post('/ai/generate',['provider'=>'anthropic','days'=>30,'consent'=>1])->assertRedirect();
        $this->assertSame('failed',AiRun::firstOrFail()->status);
        $this->get('/ai')->assertOk()->assertDontSee('private provider details');
        Http::assertSentCount(1);
    }
}
