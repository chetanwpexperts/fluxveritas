@extends('portal.layout')
@section('title','Outcome learning')
@section('content')
<section class="panel hero"><p class="eyebrow">OutraQHQ / Decision intelligence</p><h1>Outcome learning</h1><p>Review recurring patterns in historical decisions. Owner-reported outcomes and recorded evidence changes are analyzed separately.</p><p class="muted">{{ $summary['generated_at'] }} · {{ $summary['reviewed'] }} reviewed decisions · No AI calls</p><a href="{{ route('memory.index') }}">Open decision history</a></section>
@forelse($summary['groups'] as $key=>$group)
<section class="panel"><h2>{{ ucfirst(str_replace('_',' ',$key)) }}</h2><p>{{ $group['reviewed'] }} reviews · {{ $group['known_outcomes'] }} known owner-reported outcomes</p>
<table><thead><tr><th>Reported outcome</th><th>Count</th></tr></thead><tbody>
@foreach(['achieved','partial','not_achieved','unknown'] as $outcome)<tr><td>{{ str_replace('_',' ',$outcome) }}</td><td>{{ $group[$outcome] }}</td></tr>@endforeach
</tbody></table>
<p>Reported achieved share among known outcomes: {{ $group['achieved_share']===null?'Unknown':$group['achieved_share'].'%' }}</p>
<h3>Observed finding counts</h3><p>Lower: {{ $group['lower'] }} · Same: {{ $group['same'] }} · Higher: {{ $group['higher'] }} · Not comparable: {{ $group['not_comparable'] }}</p>
<p>Original check no longer matched in {{ $group['no_longer_matched'] }} reviews (included in not comparable). Absence is not proof of resolution.</p>
<p>{{ $group['guidance'] }}</p><h3>Recent examples</h3>
@foreach($group['examples'] as $example)<p><a href="{{ route('memory.show',$example['id']) }}">Decision #{{ $example['id'] }}</a> · {{ str_replace('_',' ',$example['outcome']) }} · {{ str_replace('_',' ',$example['comparison']) }} · {{ $example['reviewed_at'] }}</p>@endforeach
</section>
@empty<section class="panel"><p>No reviewed decisions yet. Record a decision and its outcome in Business Memory to build a history.</p></section>@endforelse
<p class="muted">Descriptive review statistics, not success probabilities or causal effects. Reviews may be selective, repeated or affected by changes in data coverage. No automatic policy updates or execution.</p>
@endsection
