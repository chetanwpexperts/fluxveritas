@extends('portal.layout')
@section('title','FluxAI')
@section('content')
<p><a href="{{ route('dashboard') }}">Back to workspace</a> · <a href="{{ route('ai.index') }}">Provider settings</a></p>
<section class="panel"><h1>FluxAI</h1><p>Optional customer-funded aggregate summaries. No platform AI key, automatic calls or fallback. AI output can be wrong; verify against the intelligence dashboard.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<p>Today's attempted requests (UTC): {{ $used }} / {{ $limit }}. Includes connection tests and failed requests. This is a request cap, not a monetary budget.</p>
<form method="post" action="{{ route('ai.limit') }}">@csrf<label>Daily request cap (0 disables all AI calls)<input type="number" name="daily_limit" min="0" max="50" value="{{ $limit }}" required></label><button>Save limit</button></form></section>
<section class="panel"><h2>Aggregate data preview</h2>
<form method="get" action="{{ route('ai.execution') }}"><label>Period<select name="days">@foreach([7,30,90] as $d)<option value="{{ $d }}" @selected($days===$d)>{{ $d }} days</option>@endforeach</select></label><button>Preview period</button></form>
<p>Observed records: {{ $summary['total'] }}</p>@foreach($summary['sources'] as $row)<p>{{ $row->source_type }}: {{ $row->total }}</p>@endforeach
<p>Only fixed source categories, aggregate counts and period are sent. Counts are recomputed at request time. No raw events, source names or employee information.</p>
@if($providers->isEmpty())<p>Connect your own AI provider to enable summaries.</p>@else
<form method="post" action="{{ route('ai.generate') }}">@csrf<input type="hidden" name="days" value="{{ $days }}">
<label>Provider<select name="provider">@foreach($providers as $provider)<option value="{{ $provider->provider }}">{{ $provider->provider }} / {{ $provider->model }}</option>@endforeach</select></label>
<label><input style="width:auto;display:inline" type="checkbox" name="consent" value="1" required> I authorize sending these aggregate counts to the selected provider using my API account, which may incur charges.</label>
<button @disabled($used >= $limit)>Generate AI summary</button></form>@endif</section>
<section class="panel"><h2>Execution history</h2>@forelse($runs as $run)<div style="border-top:1px solid #ddd;padding:12px 0"><strong>{{ $run->provider }} / {{ $run->model }}</strong><p>{{ $run->purpose }} · {{ $run->status }} · {{ $run->created_at }}</p><p>Reported tokens: {{ $run->input_tokens??'Unknown' }} input / {{ $run->output_tokens??'Unknown' }} output</p>
@if($run->result)<p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $run->result }}</p><form method="post" action="{{ route('ai.run.remove',$run->id) }}">@csrf @method('DELETE')<button>Delete stored summary</button></form>@endif</div>
@empty<p>No AI requests yet.</p>@endforelse
<p>@if($runs->previousPageUrl())<a href="{{ $runs->previousPageUrl() }}">Previous</a>@endif @if($runs->nextPageUrl())<a href="{{ $runs->nextPageUrl() }}">Next</a>@endif</p></section>
@endsection
