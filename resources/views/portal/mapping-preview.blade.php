@extends('portal.layout')
@section('title','Data mapping lab')
@section('content')
<p><a href="{{ route('marketplace.index') }}">Back to marketplace</a></p>
<section class="panel hero"><p class="eyebrow">FluxConnect / Mapping</p><h1>Map application data</h1><p class="muted">Preview how REST or webhook JSON becomes a common event format before configuring an integration. No external requests or event imports.</p></section>
@if($error)<p role="alert">{{ $error }}</p>@endif
<form class="panel" method="post" action="{{ route('mapping.preview') }}">@csrf
<h2>1. Sample data</h2><p>Use synthetic JSON only. Do not paste tokens, customer information or confidential payloads. Maximum 64 KiB and 100 REST records.</p>
<label>Source format<select name="mode"><option value="rest" @selected($fields['mode']==='rest')>REST list</option><option value="webhook" @selected($fields['mode']==='webhook')>Single webhook object</option></select></label>
<label>Sample JSON<textarea name="sample" required maxlength="65536" rows="8" placeholder='[{"id":"order-123","type":"order.created","timestamp":"2026-12-05T10:00:00Z"}]'></textarea></label>
<h2>2. Map fields</h2>
<label>REST items path (blank for root array; ignored for webhook)<input name="items_path" maxlength="160" value="{{ $fields['items_path'] }}"></label>
<label>Event ID path<input name="external_id" required maxlength="160" value="{{ $fields['external_id'] }}"></label>
<label>Event type path<input name="kind" required maxlength="160" value="{{ $fields['kind'] }}"></label>
<label>Timestamp path<input name="occurred_at" required maxlength="160" value="{{ $fields['occurred_at'] }}"></label>
<p>Use dot-separated keys, such as data.id. IDs and types must be strings; timestamps must include a timezone.</p><button>Preview normalized events</button></form>
@if($events!==null)
<section class="panel"><h2>3. Normalized preview</h2><p>{{ count($events) }} records validated. Showing up to 20. No records were saved.</p>
@forelse(array_slice($events,0,20) as $event)
<div class="panel"><strong>{{ $event['kind'] }}</strong><p>ID: {{ $event['external_id'] }}<br>UTC: {{ $event['occurred_at']->toIso8601String() }}</p></div>
@empty<p>Valid empty list. No events to import.</p>@endforelse
<p>Copy the field paths into the relevant connector setup. The preview does not save a mapping or change any connection.</p>
<a class="btn secondary" href="{{ route('tools.setup','rest') }}">REST setup</a> <a class="btn secondary" href="{{ route('webhooks.index') }}">Webhook setup</a>
</section>
@endif
@endsection
