@extends('portal.layout')
@section('title','Inbound webhooks')
@section('content')
<p><a href="{{ route('mapping.index') }}">Preview JSON mapping with synthetic data</a></p>
<p><a href="{{ route('tools.index') }}">Back to integrations</a></p>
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
<section class="panel"><h2>{{ $source->name }}</h2><p>Endpoint: <code>{{ route('webhooks.receive',$source->public_id) }}</code></p><p>Events: {{ $counts[$source->id]??0 }}</p>
<form method="post" action="{{ route('webhooks.rotate',$source->id) }}">@csrf<button>Rotate secret (invalidates old secret)</button></form>
<form method="post" action="{{ route('webhooks.remove',$source->id) }}">@csrf @method('DELETE')<button>Delete source and events</button></form></section>
@endforeach
<p>@if($sources->previousPageUrl())<a href="{{ $sources->previousPageUrl() }}">Previous</a>@endif @if($sources->nextPageUrl())<a href="{{ $sources->nextPageUrl() }}">Next</a>@endif</p>
@endsection
