<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\Organization;
use App\Models\User;
use App\Portal\ProductionChecks;
class PortalHardeningTest extends TestCase {
    use RefreshDatabase;
    public function test_sensitive_pages_are_not_cached_and_have_security_headers(): void{
        $org=Organization::create(['name'=>'A','slug'=>'a']);
        $u=new User(['name'=>'Owner','email'=>'owner@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();
        $this->get('/login')->assertOk()->assertHeader('X-Frame-Options','DENY')->assertHeader('Referrer-Policy','no-referrer');
        $response=$this->actingAs($u)->get('/settings/ai')->assertOk()->assertHeader('X-Content-Type-Options','nosniff');
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $this->assertStringContainsString("frame-ancestors 'none'",$response->headers->get('Content-Security-Policy'));
    }
    public function test_production_checks_reject_development_settings(): void{
        config(['app.debug'=>true,'session.secure'=>false,'mail.default'=>'log','fluxmcp.execution_enabled'=>true]);
        $failures=app(ProductionChecks::class)->failures();
        $this->assertContains('APP_DEBUG must be false',$failures);
        $this->assertContains('SESSION_SECURE_COOKIE must be true',$failures);
        $this->assertContains('MAIL_MAILER must use a real transport',$failures);
        $this->assertContains('MCP execution must remain disabled until live security review',$failures);
    }
    public function test_production_host_guard_rejects_untrusted_host(): void{
        $this->app->instance('env','production');
        config(['app.url'=>'https://portal.example.com']);
        $this->get('https://attacker.example/login')->assertStatus(400);
        $this->get('https://portal.example.com/login')->assertOk();
    }
}
