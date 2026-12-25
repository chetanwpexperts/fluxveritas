@extends('portal.layout')
@section('title','Business goal')
@section('content')
<p><a href="{{ route('goals.index') }}">Back to business goals</a> @if($goal->status==='active') · <a href="{{ route('simulation.show',$goal->id) }}">Simulate decision impact</a>@endif</p>
<section class="panel hero"><p class="eyebrow">{{ $goal->status }}</p><h1>{{ $goal->title }}</h1><p>{{ $metric['label'] }} · Target {{ $goal->direction==='at_most'?'≤':'≥' }} {{ $goal->target }} · Due {{ $goal->due_date->toDateString() }} UTC</p><p>{{ $metric['method'] }}</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($goal->status==='active')<form method="post" action="{{ route('goals.observe',$goal->id) }}">@csrf<button>Record current observation</button></form><p class="muted">At least one minute between observations. No scheduled sampling.</p>@endif</section>
<div class="grid metric-grid"><section class="panel metric"><div class="metric-label">Baseline</div><div class="metric-number">{{ $baseline?->observed_value??'Unknown' }}</div><small>{{ $baseline?->captured_at }} UTC</small></section><section class="panel metric"><div class="metric-label">Target</div><div class="metric-number">{{ $goal->target }}</div></section></div>
<section class="panel"><h2>Observation history</h2>
<table><thead><tr><th scope="col">Captured UTC</th><th scope="col">Observed</th><th scope="col">Assessment</th><th scope="col">Coverage</th></tr></thead><tbody>
@foreach($history as $point)<tr><td>{{ $point->captured_at }}</td><td>{{ $point->observed_value??'Unknown' }}</td><td>{{ \App\Portal\BusinessGoals::assessmentLabel($point->assessment) }}</td><td>{{ str_replace('_',' ',$point->coverage) }}</td></tr>@endforeach
</tbody></table>
<p>@if($history->previousPageUrl())<a href="{{ $history->previousPageUrl() }}">Previous</a>@endif @if($history->nextPageUrl())<a href="{{ $history->nextPageUrl() }}">Next</a>@endif</p>
<p class="muted">Assessment describes the recorded observation at its capture date, not a current or predicted status. Target met means the observed count meets the threshold, not proof of business success. Incomplete source coverage prevents a verified target-met assessment.</p></section>
@if($goal->status==='active')<form class="panel" method="post" action="{{ route('goals.archive',$goal->id) }}">@csrf<button class="secondary">Archive goal and retain history</button></form>@endif
@endsection
