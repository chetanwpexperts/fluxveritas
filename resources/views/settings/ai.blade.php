@extends('portal.layout')
@section('title','AI settings')
@section('content')
<p><a href="{{ route('ai.execution') }}">AI Summaries summaries and usage limits</a></p><h1>AI settings</h1><p>Bring your own provider API credentials. AI is optional and usage is billed by your provider. Consumer chat subscriptions may not include API access.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">Check the provider, model and credential fields.</p>@endif
@foreach($providers as $id => $provider)
<section class="panel"><h2>{{ $provider['label'] }}</h2><p>{{ isset($connections[$id]) ? 'Configured — test to verify' : 'Not connected' }}</p>
<form method="post" action="{{ route('ai.save') }}" autocomplete="off">@csrf
<input type="hidden" name="provider" value="{{ $id }}">
<label>API model ID<input name="model" required maxlength="160" value="{{ $connections[$id]->model ?? '' }}"></label>
<label>API key<input name="credential" type="password" required maxlength="4096" autocomplete="new-password"></label>
<button>Save / replace credential</button></form>
@if(isset($connections[$id]))
<form class="inline" method="post" action="{{ route('ai.test', $id) }}">@csrf<button>Test (may use paid API)</button></form>
<form class="inline" method="post" action="{{ route('ai.remove', $id) }}">@csrf @method('DELETE')<button>Disconnect</button></form>
@endif</section>@endforeach
@endsection
