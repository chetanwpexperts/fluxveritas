@extends('portal.layout')
@section('title','Webhook secret')
@section('content')
@php $provider=$source->provider ?? 'outraq'; @endphp
@if($provider==='shopify')
<section class="panel"><h1>Shopify is almost connected</h1>
<p>Last step, in Shopify admin: <strong>Settings → Notifications → Webhooks → Create webhook</strong>. Create one webhook for each event you want, with format <strong>JSON</strong> and this URL:</p>
<label>Webhook URL<input readonly value="{{ route('webhooks.receive',$source->public_id) }}"></label>
<p>Recommended events: <strong>Order creation</strong>, <strong>Refund create</strong>, <strong>Checkout creation</strong>, <strong>Order cancellation</strong>.</p>
<p>Events appear in OutraqHQ as <code>shopify.orders.create</code>, <code>shopify.refunds.create</code> and so on. Use those names in alert rules.</p>
@elseif($provider==='razorpay')
<section class="panel"><h1>Finish connecting Razorpay</h1>
<p>In the Razorpay Dashboard, open <strong>Account &amp; Settings → Webhooks → Add New Webhook</strong> and paste these two values. The secret is shown only now.</p>
<label>Webhook URL<input readonly value="{{ route('webhooks.receive',$source->public_id) }}"></label>
<label>Secret<input readonly value="{{ $source->secret }}" autocomplete="off"></label>
<p>Tick these events: <strong>payment.captured</strong>, <strong>payment.failed</strong>, <strong>refund.created</strong>, <strong>order.paid</strong>. Repeat in Live mode when you go live.</p>
<p>Events appear in OutraqHQ as <code>razorpay.payment.failed</code>, <code>razorpay.refund.created</code> and so on.</p>
@else
<section class="panel"><h1>Copy your webhook secret</h1><p>This secret is displayed only on creation or rotation. Store securely in your sending application.</p>
<label>Endpoint<input readonly value="{{ route('webhooks.receive',$source->public_id) }}"></label>
<label>Signing secret<input readonly value="{{ $source->secret }}" autocomplete="off"></label>
<p>Send JSON with X-Flux-Timestamp (Unix seconds) and X-Flux-Signature (lowercase hex HMAC-SHA256 of timestamp, a period, and the exact raw body using the secret as a UTF-8 string).</p>
@endif
@if(!empty($starterAlerts))<p role="status">Recommended alerts were added. You can change them on the <a href="{{ route('rules.index') }}">Business rules</a> page.</p>@endif
<a href="{{ route('webhooks.index') }}">Return to webhooks</a></section>
@endsection
