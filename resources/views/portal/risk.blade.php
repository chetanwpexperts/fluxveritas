@extends('portal.layout')
@section('title','Business risk intelligence')
@section('content')
<section class="panel hero"><p class="eyebrow">OutraQHQ / Decision intelligence</p><h1>Business risk intelligence</h1><p>Review operational exposure and unusual goal measurements. The anomaly model learns a robust historical baseline from your own workspace observations; no external AI service.</p><p class="muted">{{ $risk['generated_at'] }} · Entity batch {{ $risk['analysis']['entity_page'] }} · {{ $risk['analysis']['entities_scanned'] }} of {{ $risk['analysis']['entity_count'] }} entities analyzed.</p></section>
<div class="grid metric-grid">
@foreach(['Review first','Verify data','Operational review','Relationship review'] as $i=>$label)<section class="panel metric"><div class="metric-label">{{ $label }}</div><div class="metric-number">{{ $risk['counts'][$i] }}</div></section>@endforeach
<section class="panel metric"><div class="metric-label">Adverse goal anomalies</div><div class="metric-number">{{ $risk['anomalies'] }}</div></section></div>
<section class="panel"><h2>Historical anomaly detection</h2><p>Model: median and median absolute deviation, fitted on 14–60 distinct completed UTC days of eligible goal observations within the last 60 days. The latest observation per day is used. Current-day data is excluded from training. An adverse standardized deviation of at least 3.5 triggers review; scale has a one-count floor.</p>
@forelse($risk['signals'] as $signal)
<article class="panel"><h3><a href="{{ route('goals.show',$signal['id']) }}">{{ $signal['title'] }}</a></h3>
<p>Current observed count: {{ $signal['observed']??'Unknown' }} · Eligible historical days: {{ $signal['samples'] }} · {{ str_replace('_',' ',$signal['coverage']) }}</p>
@if($signal['status']==='unknown_coverage')<p>Insufficient current source coverage; no anomaly conclusion.</p>
@elseif($signal['status']==='insufficient_history')<p>Insufficient eligible history; record observations on at least 14 distinct days.</p>
@else<p><strong>{{ $signal['status']==='adverse_anomaly'?'Adverse anomaly — review':'No adverse anomaly detected' }}</strong></p>
<p>Learned median: {{ number_format($signal['model']['center'],2) }} · Robust scale: {{ number_format($signal['model']['scale'],2) }} · Adverse score: {{ number_format($signal['score']['adverse_score'],2) }}</p>
<p>Investigate source coverage, business changes and operational context before acting. <a href="{{ route('simulation.show',$signal['id']) }}">Compare decision scenarios</a>.</p>@endif</article>
@empty<p>No active goals. <a href="{{ route('goals.index') }}">Create a measurable goal</a>.</p>@endforelse
<p class="muted">Scores are deviations, not probabilities. The model is fitted on demand, not a trained neural network, and does not predict future failures. Partial coverage (including observed event-volume goals) is excluded. Changes in workload or source configuration can invalidate historical comparisons. No anomaly does not establish safety.</p></section>
<section class="panel"><h2>Prioritized risk review</h2>
@foreach(array_slice($risk['analysis']['items'],0,20) as $item)<p><a href="{{ $item['url'] }}">{{ $item['title'] }}</a> · Priority {{ $item['priority']+1 }}<br><small>{{ $item['reason'] }}</small></p>@endforeach
<p>Showing up to 20 recommendations from this batch. <a href="{{ route('decisions.index',['entity_page'=>$risk['analysis']['entity_page']]) }}">Full decision analysis</a>.</p>
@if($risk['analysis']['entity_page']>1)<a href="{{ route('risk.index',['entity_page'=>$risk['analysis']['entity_page']-1]) }}">Previous entities</a> @endif
@if($risk['analysis']['entity_page']*10<$risk['analysis']['entity_count'])<a href="{{ route('risk.index',['entity_page'=>$risk['analysis']['entity_page']+1]) }}">Next entities</a>@endif
</section>
<p class="muted">Risk categories are review priorities, not financial loss estimates. No automatic action, scheduled training, cross-tenant learning or stored model artifacts.</p>
@endsection
