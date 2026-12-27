<?php
namespace Tests\Feature;

use App\FluxConnect\WebhookProviders;
use App\Models\BusinessRule;
use App\Models\Organization;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Models\WebhookSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuickConnectMoreTest extends TestCase
{
    use RefreshDatabase;

    private const APP_SECRET = '0123456789abcdef0123456789abcdef';

    private function owner(): User
    {
        $org = Organization::create(['name' => 'Shop', 'slug' => 'shop']);
        $u = new User(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'secure-password-123']);
        $u->organization_id = $org->id; $u->role = 'owner'; $u->is_active = true; $u->save();
        return $u;
    }

    private function send(WebhookSource $s, string $body, array $server)
    {
        return $this->call('POST', '/api/fluxconnect/webhooks/'.$s->public_id, [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], $body);
    }

    private function whatsappBody(array $messages, array $statuses = []): string
    {
        return json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '123', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '15550001111'],
            'contacts' => [['wa_id' => '919999999999', 'profile' => ['name' => 'Customer']]],
            'messages' => $messages, 'statuses' => $statuses,
        ]]]]]]);
    }

    public function test_whatsapp_connect_handshake_and_signed_deliveries(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->post('/integrations/webhooks/quick/whatsapp', ['name' => 'WA', 'secret' => 'not-a-meta-secret'])->assertSessionHasErrors('secret');
        $this->actingAs($owner)->post('/integrations/webhooks/quick/whatsapp', ['name' => 'WA', 'secret' => strtoupper(self::APP_SECRET), 'starter_alerts' => 1])
            ->assertOk()->assertSee('Verify token')->assertDontSee(self::APP_SECRET);
        $s = WebhookSource::where('provider', 'whatsapp')->firstOrFail();
        $this->assertTrue(BusinessRule::where('organization_id', $owner->organization_id)->where('event_kind', 'whatsapp.status.failed')->exists());
        $token = WebhookProviders::whatsappVerifyToken($s->public_id);

        $url = '/api/fluxconnect/webhooks/'.$s->public_id;
        $this->get($url.'?hub.mode=subscribe&hub.verify_token='.$token.'&hub.challenge=1158201444')->assertOk()->assertSeeText('1158201444');
        $this->get($url.'?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=1158201444')->assertForbidden();
        $this->get($url.'?hub.mode=subscribe&hub.verify_token='.$token.'&hub.challenge=%3Cscript%3E')->assertForbidden();

        $body = $this->whatsappBody(
            [['id' => 'wamid.AAA111', 'timestamp' => '1766800000', 'type' => 'text', 'text' => ['body' => 'Hello, my order?']],
             ['id' => 'wamid.AAA222', 'timestamp' => '1766800005', 'type' => 'text', 'text' => ['body' => 'Hi']]],
            [['id' => 'wamid.OUT1', 'status' => 'failed', 'timestamp' => '1766800010', 'recipient_id' => '919999999999']]);
        $sig = 'sha256='.hash_hmac('sha256', $body, self::APP_SECRET);
        $this->send($s, $body, ['HTTP_X_HUB_SIGNATURE_256' => 'sha256='.str_repeat('0', 64)])->assertStatus(401);
        $this->send($s, $body, ['HTTP_X_HUB_SIGNATURE_256' => $sig])->assertCreated()->assertJson(['events' => 3]);
        $this->send($s, $body, ['HTTP_X_HUB_SIGNATURE_256' => $sig])->assertOk()->assertJson(['duplicate' => true]);
        $kinds = WebhookEvent::where('webhook_source_id', $s->id)->pluck('kind')->sort()->values()->all();
        $this->assertSame(['whatsapp.message.received', 'whatsapp.message.received', 'whatsapp.status.failed'], $kinds);
        // Nothing from the message is stored: no text, no phone number, no raw message ID.
        foreach (WebhookEvent::where('webhook_source_id', $s->id)->get() as $e) {
            $this->assertStringNotContainsString('wamid', $e->external_id);
        }
        // The same message later marked delivered is a separate event.
        $delivered = $this->whatsappBody([], [['id' => 'wamid.OUT1', 'status' => 'delivered', 'timestamp' => '1766800020']]);
        $this->send($s, $delivered, ['HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $delivered, self::APP_SECRET)])->assertCreated();
        // A signed delivery with nothing tracked is acknowledged so Meta does not retry.
        $empty = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '1', 'changes' => [['field' => 'account_update', 'value' => ['event' => 'x']]]]]]);
        $this->send($s, $empty, ['HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $empty, self::APP_SECRET)])->assertOk()->assertJson(['events' => 0]);

        $this->actingAs($owner)->post('/integrations/webhooks/'.$s->id.'/rotate')->assertStatus(422);
    }

    public function test_google_sheets_script_signs_like_an_outraq_source(): void
    {
        $owner = $this->owner();
        $page = $this->actingAs($owner)->post('/integrations/webhooks/quick/sheets', ['name' => 'Leads', 'starter_alerts' => 1])->assertOk()->assertSee('sendNewRow');
        $s = WebhookSource::where('provider', 'sheets')->firstOrFail();
        $page->assertSee($s->secret);
        $this->assertTrue(BusinessRule::where('organization_id', $owner->organization_id)->where('event_kind', 'sheets.row.added')->exists());

        // What the Apps Script sends.
        $body = json_encode(['id' => '1AbCdEfGhIjKlMnOpQrS-0-12', 'type' => 'sheets.row.added', 'occurred_at' => now()->utc()->format('Y-m-d\TH:i:s\Z')]);
        $ts = (string) now()->timestamp;
        $server = ['HTTP_X_FLUX_TIMESTAMP' => $ts, 'HTTP_X_FLUX_SIGNATURE' => hash_hmac('sha256', $ts.'.'.$body, $s->secret)];
        $this->send($s, $body, $server)->assertCreated();
        $this->send($s, $body, $server)->assertOk()->assertJson(['duplicate' => true]);
        $this->send($s, $body, ['HTTP_X_FLUX_TIMESTAMP' => $ts, 'HTTP_X_FLUX_SIGNATURE' => str_repeat('a', 64)])->assertStatus(401);
        $this->assertSame('sheets.row.added', WebhookEvent::where('webhook_source_id', $s->id)->value('kind'));
    }
}
