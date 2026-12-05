@extends('portal.layout')
@section('title','Webhook secret')
@section('content')
<section class="panel"><h1>Copy your webhook secret</h1><p>This secret is displayed only on creation or rotation. Store securely in your sending application.</p>
<label>Endpoint<input readonly value="{{ route('webhooks.receive',$source->public_id) }}"></label>
<label>Signing secret<input readonly value="{{ $source->secret }}" autocomplete="off"></label>
<p>Send JSON with X-Flux-Timestamp (Unix seconds) and X-Flux-Signature (lowercase hex HMAC-SHA256 of timestamp, a period, and the exact raw body using the secret as a UTF-8 string).</p>
<a href="{{ route('webhooks.index') }}">Return to webhooks</a></section>
@endsection
