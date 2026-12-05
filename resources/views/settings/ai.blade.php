<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AI settings | FluxVeritas</title>
<style>body{font:16px system-ui;background:#f5f7fa;color:#152238;margin:0}main{max-width:860px;margin:40px auto;padding:20px}section{background:white;border:1px solid #dce2eb;border-radius:12px;padding:24px;margin:16px 0}label{display:block;margin:12px 0}input{display:block;padding:10px;width:95%;border:1px solid #abb8c8;border-radius:6px}button{padding:10px 16px;border:0;border-radius:6px;background:#174d88;color:white;cursor:pointer}form.inline{display:inline-block;margin:8px 8px 0 0}small{color:#46566b}</style></head><body><main>
<p><a href="{{ route('ai.execution') }}">FluxAI summaries and usage limits</a></p><h1>AI settings</h1><p>Bring your own provider API credentials. AI is optional and usage is billed by your provider. Consumer chat subscriptions may not include API access.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">Check the provider, model and credential fields.</p>@endif
@foreach($providers as $id => $provider)
<section><h2>{{ $provider['label'] }}</h2><p>{{ isset($connections[$id]) ? 'Configured — test to verify' : 'Not connected' }}</p>
<form method="post" action="{{ route('ai.save') }}" autocomplete="off">@csrf
<input type="hidden" name="provider" value="{{ $id }}">
<label>API model ID<input name="model" required maxlength="160" value="{{ $connections[$id]->model ?? '' }}"></label>
<label>API key<input name="credential" type="password" required maxlength="4096" autocomplete="new-password"></label>
<button>Save / replace credential</button></form>
@if(isset($connections[$id]))
<form class="inline" method="post" action="{{ route('ai.test', $id) }}">@csrf<button>Test (may use paid API)</button></form>
<form class="inline" method="post" action="{{ route('ai.remove', $id) }}">@csrf @method('DELETE')<button>Disconnect</button></form>
@endif</section>@endforeach
</main></body></html>
