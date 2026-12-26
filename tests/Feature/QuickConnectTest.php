<?php
namespace Tests\Feature;

use App\Models\BusinessRule;
use App\Models\Organization;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Models\WebhookSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuickConnectTest extends TestCase
{
    use RefreshDatabase;

    private const SHOPIFY_KEY = 'test-signing-key-for-quick-connect';

    private function user(string $email, string $role = 'owner', ?int $org = null): User
    {
        $org ??= Organization::create(['name' => $email, 'slug' => $email])->id;
        $u = new User(['name' => 'Person '.$email, 'email' => $email, 'password' => 'secure-password-123']);
        $u->organization_id = $org; $u->role = $role; $u->is_active = true; $u->save();
        return $u;
    }

    private function shopify(WebhookSource $s, string $body, array $headers)
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }
        return $this->call('POST', '/api/fluxconnect/webhooks/'.$s->public_id, [], [], [], $server, $body);
    }

    public function test_owner_connects_shopify_with_starter_alerts_and_members_cannot(): void
    {
        $owner = $this->user('shop@example.com');
        $member = $this->user('shop-member@example.com', 'member', $owner->organization_id);
        $this->actingAs($member)->post('/integrations/webhooks/quick/shopify', ['name' => 'Store', 'secret' => self::SHOPIFY_KEY])->assertForbidden();

        $this->actingAs($owner)->get('/integrations/webhooks')->assertOk()->assertSee('Connect Shopify')->assertSee('Connect Razorpay');
        $this->post('/integrations/webhooks/quick/shopify', ['name' => 'Store', 'secret' => 'short'])->assertSessionHasErrors('secret');
        $this->post('/integrations/webhooks/quick/unknown', ['name' => 'X'])->assertNotFound();
        $response = $this->post('/integrations/webhooks/quick/shopify', ['name' => 'Store', 'secret' => self::SHOPIFY_KEY, 'starter_alerts' => 1])->assertOk();
        $response->assertSee('Shopify is almost connected')->assertSee('Recommended alerts were added')->assertDontSee(self::SHOPIFY_KEY);
        $source = WebhookSource::firstOrFail();
        $this->assertSame('shopify', $source->provider);
        $this->assertSame(self::SHOPIFY_KEY, $source->secret);
        $this->assertSame(['shopify.orders.create', 'shopify.refunds.create'],
            BusinessRule::where('organization_id', $owner->organization_id)->orderBy('id')->pluck('event_kind')->all());
        $this->post('/integrations/webhooks/'.$source->id.'/rotate')->assertStatus(422);
        $this->assertSame(self::SHOPIFY_KEY, $source->fresh()->secret);
    }

    public function test_shopify_deliveries_are_verified_deduplicated_and_typed(): void
    {
        $owner = $this->user('deliver@example.com');
        $this->actingAs($owner)->post('/integrations/webhooks/quick/shopify', ['name' => 'Store', 'secret' => self::SHOPIFY_KEY])->assertOk();
        $source = WebhookSource::firstOrFail();
        $body = '{"id":820982911946154508,"email":"buyer@example.com","total_price":"199.00"}';
        $sig = base64_encode(hash_hmac('sha256', $body, self::SHOPIFY_KEY, true));
        $headers = ['X-Shopify-Hmac-Sha256' => $sig, 'X-Shopify-Topic' => 'orders/create', 'X-Shopify-Webhook-Id' => 'b54557e4-bdd9-4b37-8a5f-bf7d70bcd043',
            'X-Shopify-Triggered-At' => '2026-12-26T10:30:00.123456789Z'];

        $this->shopify($source, $body, $headers)->assertStatus(201);
        $this->shopify($source, $body, $headers)->assertOk()->assertJson(['duplicate' => true]);
        $event = WebhookEvent::firstOrFail();
        $this->assertSame('shopify.orders.create', $event->kind);
        $this->assertSame('shopify:b54557e4-bdd9-4b37-8a5f-bf7d70bcd043', $event->external_id);
        $this->assertSame('2026-12-26 10:30:00', $event->occurred_at->utc()->format('Y-m-d H:i:s'));

        $this->shopify($source, $body, ['X-Shopify-Hmac-Sha256' => base64_encode(hash_hmac('sha256', $body, 'wrong-key-0123456789', true))] + $headers)->assertUnauthorized();
        $this->shopify($source, $body.' ', $headers)->assertUnauthorized();
        $this->shopify($source, $body, array_diff_key($headers, ['X-Shopify-Topic' => 1]))->assertStatus(422);

        // Newer deliveries drop the X- prefix.
        $this->shopify($source, $body, ['Shopify-Hmac-Sha256' => $sig, 'Shopify-Topic' => 'refunds/create', 'Shopify-Webhook-Id' => 'second-delivery-1'])->assertStatus(201);
        $this->assertSame(['shopify.orders.create', 'shopify.refunds.create'], WebhookEvent::orderBy('id')->pluck('kind')->all());
        $this->assertDatabaseMissing('webhook_events', ['kind' => 'buyer@example.com']);
    }

    public function test_razorpay_connect_shows_generated_secret_and_verifies_events(): void
    {
        $owner = $this->user('rzp@example.com');
        $this->actingAs($owner)->post('/integrations/webhooks/quick/razorpay', ['name' => 'Razorpay', 'secret' => 'not-allowed'])->assertSessionHasErrors('secret');
        $response = $this->post('/integrations/webhooks/quick/razorpay', ['name' => 'Razorpay', 'starter_alerts' => 0])->assertOk();
        $source = WebhookSource::firstOrFail();
        $this->assertSame('razorpay', $source->provider);
        $response->assertSee('Finish connecting Razorpay')->assertSee($source->secret)->assertDontSee('Recommended alerts were added');
        $this->assertSame(0, BusinessRule::count());

        $body = json_encode(['entity' => 'event', 'event' => 'payment.failed', 'created_at' => 1798281000, 'payload' => ['payment' => ['entity' => ['id' => 'pay_X', 'amount' => 50000]]]]);
        $ok = ['X-Razorpay-Signature' => hash_hmac('sha256', $body, $source->secret), 'X-Razorpay-Event-Id' => 'NmEvt001'];
        $this->shopify($source, $body, $ok)->assertStatus(201);
        $this->shopify($source, $body, $ok)->assertOk()->assertJson(['duplicate' => true]);
        $event = WebhookEvent::firstOrFail();
        $this->assertSame('razorpay.payment.failed', $event->kind);
        $this->assertSame(1798281000, $event->occurred_at->getTimestamp());
        $this->shopify($source, $body, ['X-Razorpay-Signature' => str_repeat('a', 64)] + $ok)->assertUnauthorized();
        $this->shopify($source, $body, ['X-Razorpay-Signature' => $ok['X-Razorpay-Signature']])->assertStatus(422);

        $this->post('/integrations/webhooks/'.$source->id.'/rotate')->assertOk()->assertSee('Finish connecting Razorpay');
        $this->shopify($source, $body, ['X-Razorpay-Event-Id' => 'NmEvt002'] + $ok)->assertUnauthorized();
    }

    public function test_existing_sources_still_require_outraq_signatures(): void
    {
        $owner = $this->user('classic@example.com');
        $this->actingAs($owner)->post('/integrations/webhooks', ['name' => 'Classic', 'external_id' => 'id', 'kind' => 'type', 'occurred_at' => 'timestamp'])->assertOk();
        $source = WebhookSource::firstOrFail();
        $this->assertSame('outraq', $source->fresh()->provider);
        $body = '{"id":"e1","type":"order.created","timestamp":"2026-12-26T10:00:00Z"}';
        $this->shopify($source, $body, ['X-Shopify-Hmac-Sha256' => base64_encode(hash_hmac('sha256', $body, $source->secret, true)), 'X-Shopify-Topic' => 'orders/create', 'X-Shopify-Webhook-Id' => 'x1'])->assertUnauthorized();
        $ts = (string) now()->timestamp;
        $this->shopify($source, $body, ['X-Flux-Timestamp' => $ts, 'X-Flux-Signature' => hash_hmac('sha256', $ts.'.'.$body, $source->secret)])->assertStatus(201);
    }
}
