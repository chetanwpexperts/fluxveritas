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
@elseif($provider==='whatsapp')
<section class="panel"><h1>Finish connecting WhatsApp</h1>
<p>In your Meta app, open <strong>WhatsApp → Configuration → Webhook → Edit</strong> and paste these two values, then click <strong>Verify and save</strong>.</p>
<label>Callback URL<input readonly value="{{ route('webhooks.receive',$source->public_id) }}"></label>
<label>Verify token<input readonly value="{{ \App\FluxConnect\WebhookProviders::whatsappVerifyToken($source->public_id) }}" autocomplete="off"></label>
<p>Then, under <strong>Webhook fields</strong>, subscribe to <strong>messages</strong>. Every delivery is checked against your app secret.</p>
<p>Events appear as <code>whatsapp.message.received</code> and <code>whatsapp.status.sent</code>, <code>.delivered</code>, <code>.read</code> or <code>.failed</code>. OutraqHQ keeps only an ID, the type and the time: never message text or phone numbers.</p>
@elseif($provider==='sheets')
@php
$script="const OUTRAQ_URL = '".route('webhooks.receive',$source->public_id)."';\nconst OUTRAQ_SECRET = '".$source->secret."';\n\n// Sends one event for each new row. Only the sheet, row number and time leave your sheet, never the row's contents.\nfunction sendNewRow(e) {\n  const range = e && e.range ? e.range : SpreadsheetApp.getActiveSheet().getDataRange();\n  const sheet = range.getSheet();\n  const row = e && e.range ? e.range.getRow() : sheet.getLastRow();\n  const id = [SpreadsheetApp.getActiveSpreadsheet().getId().slice(0, 20), sheet.getSheetId(), row].join('-');\n  const body = JSON.stringify({ id: id, type: 'sheets.row.added', occurred_at: new Date().toISOString().replace(/\\.\\d{3}Z$/, 'Z') });\n  const ts = Math.floor(Date.now() / 1000).toString();\n  const sig = Utilities.computeHmacSha256Signature(ts + '.' + body, OUTRAQ_SECRET)\n    .map(function (b) { return ('0' + (b & 0xff).toString(16)).slice(-2); }).join('');\n  UrlFetchApp.fetch(OUTRAQ_URL, { method: 'post', contentType: 'application/json', payload: body,\n    headers: { 'X-Flux-Timestamp': ts, 'X-Flux-Signature': sig }, muteHttpExceptions: true });\n}\n";
@endphp
<section class="panel"><h1>Finish connecting Google Sheets</h1>
<p>1. Open your sheet and choose <strong>Extensions → Apps Script</strong>. Replace everything there with this script and click <strong>Save</strong>. It contains your secret, which is shown only now.</p>
<label>Script<textarea readonly rows="18" class="code-block">{{ $script }}</textarea></label>
<p>2. In Apps Script, open <strong>Triggers</strong> (clock icon) → <strong>Add trigger</strong>: function <code>sendNewRow</code>, event source <strong>From spreadsheet</strong>, event type <strong>On form submit</strong> (or <strong>On change</strong> for rows typed by hand). Allow the permissions Google asks for.</p>
<p>New rows then appear in OutraqHQ as <code>sheets.row.added</code>. The cells themselves never leave your sheet.</p>
@else
<section class="panel"><h1>Copy your webhook secret</h1><p>This secret is displayed only on creation or rotation. Store securely in your sending application.</p>
<label>Endpoint<input readonly value="{{ route('webhooks.receive',$source->public_id) }}"></label>
<label>Signing secret<input readonly value="{{ $source->secret }}" autocomplete="off"></label>
<p>Send JSON with X-Flux-Timestamp (Unix seconds) and X-Flux-Signature (lowercase hex HMAC-SHA256 of timestamp, a period, and the exact raw body using the secret as a UTF-8 string).</p>
@endif
@if(!empty($starterAlerts))<p role="status">Recommended alerts were added. You can change them on the <a href="{{ route('rules.index') }}">Business rules</a> page.</p>@endif
<a href="{{ route('webhooks.index') }}">Return to webhooks</a></section>
@endsection
