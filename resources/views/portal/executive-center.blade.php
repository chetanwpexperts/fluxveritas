@extends('portal.layout')
@section('title','Executive command center')
@section('content')
@php($risk=$brief['risk'])
@php($analysis=$risk['analysis'])
@php($ops=$brief['operations'])
<section class="panel hero"><p class="eyebrow">OutraQHQ / Executive intelligence</p><h1>Executive command center</h1><p>One place to inspect operational evidence, business goals, risk signals, decisions and follow-up reviews.</p><p class="muted">Generated {{ $brief['generated_at'] }} · On-demand analysis · {{ $analysis['entities_scanned'] }} of {{ $analysis['entity_count'] }} entities scanned in batch {{ $analysis['entity_page'] }}.</p><p><a href="{{ route('executive.index',['entity_page'=>$analysis['entity_page']]) }}">Refresh analysis</a> · <a href="{{ route('decisions.index',['entity_page'=>$analysis['entity_page']]) }}">Full decision engine</a></p></section>
<div class="grid metric-grid">
@foreach([['Review first',$risk['counts'][0],'decisions.index'],['Verify data',$risk['counts'][1],'risk.index'],['Adverse goal anomalies',$risk['anomalies'],'risk.index'],['Pending approvals',$ops['operations']['approvals'],'workflows.index'],['Reviews due',$brief['reviews_due'],'memory.index'],['Active goals',$analysis['goal_count'],'goals.index']] as [$label,$value,$route])
<section class="panel metric"><div class="metric-label"><a href="{{ route($route) }}">{{ $label }}</a></div><div class="metric-number">{{ $value }}</div></section>
@endforeach
</div>
<section class="panel"><h2>Priority briefing</h2><p>Review order is deterministic, not a quantified risk probability. Workspace recommendations repeat across entity batches; counts are not a global conflict total.</p>
@forelse(array_slice($analysis['items'],0,8) as $item)
<article><h3><a href="{{ $item['url'] }}">{{ $item['title'] }}</a></h3><p>Priority {{ $item['priority']+1 }} · {{ $item['reason'] }}</p><p>{{ $item['action'] }}</p>
@foreach(array_slice($item['records'],0,2) as $record)<p><small><a href="{{ $record['url'] }}">{{ $record['label'] }}</a> · {{ $record['reference'] }}</small></p>@endforeach
@if($item['history'])<p><small>Historical context: {{ $item['history']['reviewed'] }} reviews · {{ $item['history']['achieved'] }} reported achieved. <a href="{{ route('learning.index') }}">Review history</a></small></p>@endif</article>
@empty<p>No matching recommendations in this batch. This does not establish business health.</p>@endforelse
<p>Showing up to eight recommendations. <a href="{{ route('decisions.index',['entity_page'=>$analysis['entity_page']]) }}">Inspect all recommendations in this batch</a>.</p>
@if($analysis['entity_page']>1)<a href="{{ route('executive.index',['entity_page'=>$analysis['entity_page']-1]) }}">Previous entities</a> @endif
@if($analysis['entity_page']*10<$analysis['entity_count'])<a href="{{ route('executive.index',['entity_page'=>$analysis['entity_page']+1]) }}">Next entities</a>@endif
</section>
<section class="panel"><h2>Business goals</h2><p>Target met: {{ $brief['goal_statuses']['target_met'] }} · Past due: {{ $brief['goal_statuses']['past_due'] }} · Target gap: {{ $brief['goal_statuses']['below_target'] }} · Unknown or unverified: {{ $brief['goal_statuses']['unknown']+$brief['goal_statuses']['unverified_target'] }}</p>
@forelse(array_slice($brief['goals'],0,8) as $goal)<p><a href="{{ route('goals.show',$goal['id']) }}">{{ $goal['title'] }}</a> · Observed {{ $goal['observed']??'Unknown' }} / target {{ $goal['target'] }} · {{ \App\Portal\BusinessGoals::assessmentLabel($goal['assessment']) }} · {{ str_replace('_',' ',$goal['coverage']) }} · Due {{ $goal['due'] }} UTC. <a href="{{ route('simulation.show',$goal['id']) }}">Compare scenarios</a></p>
@empty<p>No active goals.</p>@endforelse
<p><a href="{{ route('goals.index') }}">All business goals</a></p></section>
<section class="panel"><h2>Statistical learning and risk signals</h2><p>{{ $brief['modeled_goals'] }} of {{ $analysis['goal_count'] }} active goals have an eligible historical baseline for anomaly scoring. At least 14 distinct eligible observation days are required.</p>
@forelse(array_slice($brief['anomalies'],0,8) as $signal)<p><strong><a href="{{ route('goals.show',$signal['id']) }}">{{ $signal['title'] }}</a></strong> · Observed {{ $signal['observed'] }} · Learned median {{ number_format($signal['model']['center'],2) }} · Adverse score {{ number_format($signal['score']['adverse_score'],2) }}</p>
@empty<p>No adverse anomalies among eligible measurements. Goals without an eligible model are unassessed, not healthy by default.</p>@endforelse
<p><a href="{{ route('risk.index',['entity_page'=>$analysis['entity_page']]) }}">Inspect model coverage and risk analysis</a></p></section>
<section class="panel"><h2>Operational oversight</h2><p>{{ $ops['active_projects'] }} active projects · {{ $ops['overdue_tasks'] }} overdue tasks · {{ $ops['operations']['connections'] }} polling connections · {{ $ops['operations']['unverified'] }} unverified · {{ $ops['operations']['failed_syncs'] }} latest failed runs · {{ $ops['operations']['open_alerts'] }} open alerts · {{ $ops['operations']['queued'] }} queued workflow runs.</p>
<p>{{ $ops['activity']['total'] }} observed events in seven UTC calendar days including the current partial day; not a productivity measure.</p>
@foreach($ops['operations']['pending'] as $run)<p>Approval pending: {{ $run->name }} · Run #{{ $run->id }} · {{ $run->created_at }}</p>@endforeach
<p><a href="{{ route('workflows.index') }}">Review automation approvals</a> · <a href="{{ route('rules.index') }}">Review alerts</a> · <a href="{{ route('tools.index') }}">Inspect integrations</a></p></section>
<section class="panel"><h2>Decision follow-through</h2><p>{{ $brief['open_decisions'] }} open decisions · {{ $brief['reviews_due'] }} reviews due today or earlier (UTC).</p>
@foreach($brief['due_decisions'] as $decision)<p><a href="{{ route('memory.show',$decision->id) }}">{{ $decision->title }}</a> · Review due {{ $decision->review_due_date->toDateString() }}</p>@endforeach
<p>Recorded owner-reported outcomes: {{ $brief['outcomes']['achieved'] }} achieved · {{ $brief['outcomes']['partial'] }} partial · {{ $brief['outcomes']['not_achieved'] }} not achieved · {{ $brief['outcomes']['unknown'] }} unknown.</p><p><a href="{{ route('memory.index') }}">Business memory</a> · <a href="{{ route('learning.index') }}">Outcome learning</a></p></section>
<p class="muted">This view is read-only. Measurements come from separate queries and can change during analysis. No automatic execution, financial forecasting, continuous monitoring or guarantee of completeness.</p>
@endsection
