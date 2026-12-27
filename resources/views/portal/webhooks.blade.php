@extends('portal.layout')
@section('title','Inbound webhooks')
@section('content')
<p><a href="{{ route('mapping.index') }}">Preview JSON mapping with synthetic data</a></p>
<p><a href="{{ route('tools.index') }}">Back to integrations</a></p>
<section class="panel"><h1>Quick connect</h1>
<p>Connect your store, payments, WhatsApp or a Google Sheet in a few minutes. No technical setup: we check every event's signature, keep only its ID, type and time, and never store order or customer details.</p>
<div class="grid quick-connect">
<form class="panel" method="post" action="{{ route('webhooks.quick','shopify') }}">@csrf
<h2>Shopify</h2>
<p>Orders, refunds and checkouts from your Shopify store.</p>
<ol class="steps"><li>In Shopify admin, open <strong>Settings → Notifications → Webhooks</strong>.</li><li>Copy the key shown after "Your webhooks will be signed with".</li><li>Paste it below and click Connect.</li></ol>
<label>Name<input name="name" value="Shopify store" required maxlength="120"></label>
<label>Shopify signing key<input name="secret" required minlength="16" maxlength="200" autocomplete="off" placeholder="Paste the key from Shopify"></label>
<input type="hidden" name="starter_alerts" value="0"><label class="checkbox"><input type="checkbox" name="starter_alerts" value="1" checked> Also add recommended alerts (no orders in 24 hours, several refunds)</label>
<button>Connect Shopify</button></form>
<form class="panel" method="post" action="{{ route('webhooks.quick','razorpay') }}">@csrf
<h2>Razorpay</h2>
<p>Payments, failed payments and refunds from Razorpay.</p>
<ol class="steps"><li>Click Connect. We create a private address and secret for you.</li><li>Paste both into Razorpay under <strong>Account &amp; Settings → Webhooks</strong>.</li><li>Tick the events we list on the next page.</li></ol>
<label>Name<input name="name" value="Razorpay" required maxlength="120"></label>
<input type="hidden" name="starter_alerts" value="0"><label class="checkbox"><input type="checkbox" name="starter_alerts" value="1" checked> Also add recommended alerts (failing payments, rising refunds)</label>
<button>Connect Razorpay</button></form>
<form class="panel" method="post" action="{{ route('webhooks.quick','whatsapp') }}">@csrf
<h2>WhatsApp Business</h2>
<p>Incoming messages and delivery problems from the WhatsApp Business Platform (Cloud API).</p>
<ol class="steps"><li>In your Meta app, open <strong>App settings → Basic</strong> and copy the <strong>App secret</strong>.</li><li>Paste it below and click Connect.</li><li>On the next page, copy the address and verify token into <strong>WhatsApp → Configuration → Webhook</strong>.</li></ol>
<label>Name<input name="name" value="WhatsApp Business" required maxlength="120"></label>
<label>Meta app secret<input name="secret" required pattern="[A-Fa-f0-9]{32}" maxlength="32" autocomplete="off" placeholder="32 characters from Meta"></label>
<input type="hidden" name="starter_alerts" value="0"><label class="checkbox"><input type="checkbox" name="starter_alerts" value="1" checked> Also add recommended alerts (messages failing to deliver, no customer messages in 24 hours)</label>
<button>Connect WhatsApp</button></form>
<form class="panel" method="post" action="{{ route('webhooks.quick','sheets') }}">@csrf
<h2>Google Sheets</h2>
<p>New rows in a sheet, for example orders or leads from a Google Form.</p>
<ol class="steps"><li>Click Connect. We create a private address and secret.</li><li>Copy the ready-made script into your sheet under <strong>Extensions → Apps Script</strong>.</li><li>Add a trigger so it runs when a row is added.</li></ol>
<label>Name<input name="name" value="Google Sheets" required maxlength="120"></label>
<input type="hidden" name="starter_alerts" value="0"><label class="checkbox"><input type="checkbox" name="starter_alerts" value="1" checked> Also add a recommended alert (no new rows in 24 hours)</label>
<button>Connect Google Sheets</button></form>
</div></section>
<section class="panel"><h1>Inbound webhooks</h1><p>Accept signed events from external tools or a customer-controlled adapter. Only event ID, type and timestamp are retained. Do not put personal information into those fields.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">Check name and mapping paths.</p>@endif
<form method="post" action="{{ route('webhooks.create') }}">@csrf
<label>Source name<input name="name" required maxlength="120"></label>
<label>Event ID JSON path<input name="external_id" value="id" required></label>
<label>Event type JSON path<input name="kind" value="type" required></label>
<label>Timestamp JSON path<input name="occurred_at" value="timestamp" required></label>
<button>Create signed endpoint</button></form></section>
@foreach($sources as $source)
<section class="panel"><h2>{{ $source->name }} @if($source->provider!=='outraq')<small>({{ ucfirst($source->provider) }})</small>@endif</h2><p>Endpoint: <code>{{ route('webhooks.receive',$source->public_id) }}</code></p><p>Events: {{ $counts[$source->id]??0 }}</p>
@if($source->provider==='shopify')<p class="muted">Shopify issues this signing key. If you change it in Shopify, delete this source and connect again.</p>
@else<form method="post" action="{{ route('webhooks.rotate',$source->id) }}">@csrf<button>Rotate secret (invalidates old secret)</button></form>@endif
<form method="post" action="{{ route('webhooks.remove',$source->id) }}">@csrf @method('DELETE')<button>Delete source and events</button></form></section>
@endforeach
<p>@if($sources->previousPageUrl())<a href="{{ $sources->previousPageUrl() }}">Previous</a>@endif @if($sources->nextPageUrl())<a href="{{ $sources->nextPageUrl() }}">Next</a>@endif</p>
@endsection
