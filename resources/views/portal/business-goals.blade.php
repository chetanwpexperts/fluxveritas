@extends('portal.layout')
@section('title','Business goals')
@section('content')
<section class="panel hero"><p class="eyebrow">OutraQHQ / Decision intelligence</p><h1>Business goals</h1><p>Set measurable operational targets and compare saved observations with the baseline. Owner-only. No AI or automatic actions.</p></section>
<section class="panel"><h2>Create a measurable goal</h2>
@if($errors->any())<p role="alert">Check goal title, metric, target and date.</p>@endif
<form method="post" action="{{ route('goals.create') }}">@csrf
<label>Goal title<input name="title" maxlength="150" required></label>
<label>Metric<select name="metric">@foreach($metrics as $key=>$metric)<option value="{{ $key }}">{{ $metric['label'] }} ({{ $metric['direction']==='at_most'?'at most':'at least' }})</option>@endforeach</select></label>
<label>Target count<input type="number" name="target" min="0" max="1000000" required></label>
<label>Target date (UTC)<input type="date" name="due_date" required min="{{ now()->utc()->toDateString() }}"></label>
<p class="muted">A baseline is captured from the current stored records. Missing sources produce an unknown measurement rather than a false zero.</p><button>Create goal</button></form></section>
<section class="panel"><h2>Goal portfolio</h2>
@forelse($goals as $goal)
@php($observation=$latest->get($goal->id))
<p><a href="{{ route('goals.show',$goal->id) }}">{{ $goal->title }}</a> · {{ $goal->status }}<br><small>{{ $metrics[$goal->metric]['label'] }} · Target {{ $goal->direction==='at_most'?'≤':'≥' }} {{ $goal->target }} · Last recorded value {{ $observation?->observed_value??'Unknown' }} · {{ str_replace('_',' ',$observation?->assessment??'unknown') }} @if($observation) · {{ $observation->captured_at }} UTC @endif</small></p>
@empty<p>No goals yet.</p>@endforelse
<p>@if($goals->previousPageUrl())<a href="{{ $goals->previousPageUrl() }}">Previous</a>@endif @if($goals->nextPageUrl())<a href="{{ $goals->nextPageUrl() }}">Next</a>@endif</p></section>
@endsection
