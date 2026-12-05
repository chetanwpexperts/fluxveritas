@extends('portal.layout')
@section('title','Evidence center')
@section('content')
<section class="panel hero"><p class="eyebrow">OutraQHQ / Decision intelligence</p><h1>Evidence center</h1><p>Understand why an operational condition needs review, inspect the supporting records and decide what to do next.</p><p class="muted">Read-only deterministic analysis · {{ $scan['generated_at'] }} UTC · No AI calls</p><a class="btn secondary" href="{{ route('evidence.index') }}">Refresh analysis</a></section>
<h2 class="section-title">Current findings ({{ count($scan['findings']) }})</h2>
@forelse($scan['findings'] as $finding)
<section class="panel">
<div class="command-heading"><div><p class="eyebrow">{{ $finding['category']==='coverage'?'Data coverage review':'Operational attention' }}</p><h2>{{ $finding['title'] }}</h2></div><div class="metric-number">{{ number_format($finding['count']) }}</div></div>
<h3>Why this finding appeared</h3><p>{{ $finding['method'] }}</p>
<h3>Supporting evidence</h3><p class="muted">Source: {{ $finding['source'] }} · Up to 10 supporting records or aggregate comparisons.</p>
@foreach($finding['records'] as $record)<p><a href="{{ $record['url'] }}">{{ $record['label'] }}</a> · {{ $record['reference'] }}<br><small>{{ $record['detail'] }}</small></p>@endforeach
<h3>Recommended next step</h3><p>{{ $finding['recommendation'] }}</p>
</section>
@empty
<section class="panel"><h2>No matching findings in accessible records</h2><p>This does not establish that the business is healthy. Missing data, unconnected tools and conditions outside these checks may hide problems.</p></section>
@endforelse
<p class="muted">Findings are generated from current stored records, not a transactionally frozen snapshot. Recommendations are fixed review guidance, not causal diagnoses, predictions or employee scores. No action is executed automatically.</p>
@endsection
