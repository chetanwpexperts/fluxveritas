<?php
namespace App\FluxConnect;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Signature checks and event extraction for ready-made sources. Only an event ID,
 * a type and a time are kept; the body is never stored.
 */
final class WebhookProviders
{
    public const PROVIDERS = ['shopify', 'razorpay', 'whatsapp', 'sheets'];

    /** Most events read from one WhatsApp delivery (Meta can batch several). */
    public const MAX_BATCH = 50;

    /** Ready-made alerts offered when a source is connected. */
    public const STARTER_RULES = [
        'shopify' => [
            ['name' => 'No new Shopify orders in 24 hours', 'condition' => 'event_below', 'event_kind' => 'shopify.orders.create', 'window_hours' => 24, 'threshold' => 1],
            ['name' => 'Several Shopify refunds today', 'condition' => 'event_at_least', 'event_kind' => 'shopify.refunds.create', 'window_hours' => 24, 'threshold' => 3],
        ],
        'razorpay' => [
            ['name' => 'Razorpay payments failing', 'condition' => 'event_at_least', 'event_kind' => 'razorpay.payment.failed', 'window_hours' => 24, 'threshold' => 3],
            ['name' => 'Razorpay refunds rising', 'condition' => 'event_at_least', 'event_kind' => 'razorpay.refund.created', 'window_hours' => 24, 'threshold' => 3],
        ],
        'whatsapp' => [
            ['name' => 'WhatsApp messages failing to deliver', 'condition' => 'event_at_least', 'event_kind' => 'whatsapp.status.failed', 'window_hours' => 24, 'threshold' => 3],
            ['name' => 'No WhatsApp customer messages in 24 hours', 'condition' => 'event_below', 'event_kind' => 'whatsapp.message.received', 'window_hours' => 24, 'threshold' => 1],
        ],
        'sheets' => [
            ['name' => 'No new Google Sheets rows in 24 hours', 'condition' => 'event_below', 'event_kind' => 'sheets.row.added', 'window_hours' => 24, 'threshold' => 1],
        ],
    ];

    public static function verified(string $provider, Request $request, string $raw, string $secret): bool
    {
        if ($provider === 'shopify') {
            $sig = self::shopifyHeader($request, 'Hmac-Sha256');
            return preg_match('/\A[A-Za-z0-9+\/]{43}=\z/', $sig) === 1
                && hash_equals(base64_encode(hash_hmac('sha256', $raw, $secret, true)), $sig);
        }
        if ($provider === 'whatsapp') {
            // Meta signs the raw body with the app secret: X-Hub-Signature-256: sha256=<hex>.
            $sig = (string) $request->header('X-Hub-Signature-256', '');
            return preg_match('/\Asha256=[a-f0-9]{64}\z/', $sig) === 1 && hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $sig);
        }
        if ($provider === 'razorpay') {
            $sig = (string) $request->header('X-Razorpay-Signature', '');
            return preg_match('/\A[a-f0-9]{64}\z/', $sig) === 1 && hash_equals(hash_hmac('sha256', $raw, $secret), $sig);
        }
        return false;
    }

    /** Token Meta sends back when the webhook is added; derived, so nothing extra is stored. */
    public static function whatsappVerifyToken(string $publicId): string
    {
        return substr(hash_hmac('sha256', 'whatsapp-verify:'.$publicId, (string) config('app.key')), 0, 32);
    }

    /**
     * WhatsApp deliveries can carry several messages and status updates.
     * Kept per item: its ID, type and time only, never message text or phone numbers.
     *
     * @return list<array{external_id:string,kind:string,occurred_at:Carbon}>
     */
    public static function whatsappEvents(array $payload): array
    {
        if (($payload['object'] ?? null) !== 'whatsapp_business_account' || !is_array($payload['entry'] ?? null)) {
            throw new InvalidArgumentException('Not a WhatsApp Business delivery.');
        }
        $events = [];
        foreach ($payload['entry'] as $entry) {
            foreach ((is_array($entry['changes'] ?? null) ? $entry['changes'] : []) as $change) {
                $value = is_array($change['value'] ?? null) ? $change['value'] : [];
                foreach ((is_array($value['messages'] ?? null) ? $value['messages'] : []) as $m) {
                    $events[] = self::whatsappItem($m['id'] ?? null, 'whatsapp.message.received', $m['timestamp'] ?? null, 'message');
                }
                foreach ((is_array($value['statuses'] ?? null) ? $value['statuses'] : []) as $s) {
                    $status = $s['status'] ?? null;
                    if (!is_string($status) || !preg_match('/\A[a-z_]{1,30}\z/', $status)) {
                        continue;
                    }
                    $events[] = self::whatsappItem($s['id'] ?? null, 'whatsapp.status.'.$status, $s['timestamp'] ?? null, $status);
                }
            }
        }
        return array_slice(array_values(array_filter($events)), 0, self::MAX_BATCH);
    }

    private static function whatsappItem(mixed $id, string $kind, mixed $timestamp, string $suffix): ?array
    {
        if (!is_string($id) || !preg_match('/\A[A-Za-z0-9_.=:+\/-]{1,150}\z/', $id)) {
            return null;
        }
        $ts = is_string($timestamp) && ctype_digit($timestamp) ? (int) $timestamp : (is_int($timestamp) ? $timestamp : 0);
        $time = $ts > 0 && $ts < 4102444800 ? Carbon::createFromTimestampUTC($ts) : now()->utc();
        // A message ID gets one status update per stage (sent, delivered, read), so the stage is part of the key.
        return ['external_id' => 'whatsapp:'.substr(hash('sha256', $id), 0, 40).':'.$suffix, 'kind' => $kind, 'occurred_at' => $time];
    }

    /** Classic deliveries use X-Shopify-* headers; newer ones drop the X- prefix. */
    private static function shopifyHeader(Request $request, string $name): string
    {
        return (string) ($request->header('X-Shopify-'.$name) ?? $request->header('Shopify-'.$name) ?? '');
    }

    /** @return array{external_id:string,kind:string,occurred_at:Carbon} */
    public static function event(string $provider, Request $request, array $payload): array
    {
        if ($provider === 'shopify') {
            $id = self::shopifyHeader($request, 'Webhook-Id');
            $topic = self::shopifyHeader($request, 'Topic');
            if (!preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $id) || !preg_match('/\A[a-z_]{1,40}\/[a-z_]{1,40}\z/', $topic)) {
                throw new InvalidArgumentException('Missing Shopify headers.');
            }
            $at = self::shopifyHeader($request, 'Triggered-At');
            $time = preg_match('/\A([0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2})(?:\.([0-9]{1,9}))?(Z|[+-][0-9]{2}:[0-9]{2})\z/', $at, $m)
                ? Carbon::parse($m[1].(isset($m[2]) && $m[2] !== '' ? '.'.substr($m[2], 0, 6) : '').$m[3])->utc()
                : now()->utc();
            return ['external_id' => 'shopify:'.$id, 'kind' => 'shopify.'.str_replace('/', '.', $topic), 'occurred_at' => $time];
        }
        if ($provider === 'razorpay') {
            $id = (string) $request->header('X-Razorpay-Event-Id', '');
            $event = $payload['event'] ?? null;
            $created = $payload['created_at'] ?? null;
            if (!preg_match('/\A[A-Za-z0-9_]{1,100}\z/', $id) || !is_string($event) || !preg_match('/\A[a-z_]{1,40}(?:\.[a-z_]{1,40}){1,3}\z/', $event)) {
                throw new InvalidArgumentException('Missing Razorpay event fields.');
            }
            $time = is_int($created) && $created > 0 && $created < 4102444800 ? Carbon::createFromTimestampUTC($created) : now()->utc();
            return ['external_id' => 'razorpay:'.$id, 'kind' => 'razorpay.'.$event, 'occurred_at' => $time];
        }
        throw new InvalidArgumentException('Unknown provider.');
    }
}
