@extends('portal.layout')
@section('title','Decision engine')
@section('content')
<section class="panel hero"><p class="eyebrow">OutraQHQ / Decision intelligence</p><h1>Decision engine</h1><p>Prioritized review recommendations based on actual evidence, active goals and mapped record conflicts. No AI calls or automatic execution.</p><p class="muted">{{ $analysis['generated_at'] }} · {{ $analysis['goal_count'] }} active goals · {{ $analysis['entities_scanned'] }} of {{ $analysis['entity_count'] }} entities scanned on this page.</p>
<p>Priority policy: observed mismatches and overdue target gaps first, data verification next, other operational conditions next, relationship review last. Priorities are deterministic review order, not estimated financial risk.</p></section>
<section class="panel"><p>Entity analysis page {{ $analysis['entity_page'] }}. Workspace evidence and goal recommendations repeat on each page. Entity findings cover only the selected batch.</p>
@if($analysis['entity_page']>1)<a href="{{ route('decisions.index',['entity_page'=>$analysis['entity_page']-1]) }}">Previous entities</a> @endif
@if($analysis['entity_page']*10<$analysis['entity_count'])<a href="{{ route('decisions.index',['entity_page'=>$analysis['entity_page']+1]) }}">Next entities</a>@endif</section>
@forelse($analysis['items'] as $item)
<section class="panel"><p class="eyebrow">{{ ['Priority 1 — Review first','Priority 2 — Verify data','Priority 3 — Operational review','Priority 4 — Relationship review'][$item['priority']] }}</p><h2>{{ $item['title'] }}</h2>
<p>{{ $item['reason'] }}</p><p>{{ $item['method'] }}</p>
@if($item['count']!==null)<p>Observed count: {{ $item['count'] }}</p>@endif
@foreach($item['records'] as $record)<p><a href="{{ $record['url'] }}">{{ $record['label'] }}</a> · {{ $record['reference'] }}<br><small>{{ $record['detail'] }}</small></p>@endforeach
@foreach($item['goals'] as $goal)<p><a href="{{ route('goals.show',$goal['id']) }}">{{ $goal['title'] }}</a> · Observed {{ $goal['observed']??'Unknown' }} / target {{ $goal['target'] }} · {{ \App\Portal\BusinessGoals::assessmentLabel($goal['assessment']) }} · {{ str_replace('_',' ',$goal['coverage']) }} · Due {{ $goal['due'] }} UTC. <a href="{{ route('simulation.show',$goal['id']) }}">Compare scenarios</a></p>@endforeach
<h3>Recommended next step</h3><p>{{ $item['action'] }}</p><p><a href="{{ $item['url'] }}">Inspect supporting analysis</a></p>
@if($item['history'])
<p><strong>Historical context:</strong> {{ $item['history']['reviewed'] }} reviewed decisions of this finding type; {{ $item['history']['achieved'] }} reported achieved, {{ $item['history']['partial'] }} partial, {{ $item['history']['not_achieved'] }} not achieved, {{ $item['history']['unknown'] }} unknown.</p><p>{{ $item['history']['guidance'] }} <a href="{{ route('learning.index') }}">Inspect outcome history</a></p>
@endif
@if($item['finding_key'])<p class="muted">To retain a decision, use the record-decision form in the Evidence Center.</p>@endif
</section>
@empty<section class="panel"><p>No matching recommendations in this scan. This is not a guarantee of business health or completeness.</p></section>@endforelse
<p class="muted">Goals and findings are measured during separate queries; records may change during the scan. Related goals share a metric, not a proven causal relationship. No predictions or actions are generated automatically.</p>
@endsection
