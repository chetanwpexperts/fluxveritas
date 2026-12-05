@extends('portal.layout')
@section('title','Entity conflict analysis')
@section('content')
<p><a href="{{ route('conflicts.index') }}">All entities</a> · <a href="{{ route('entities.show',$scan['entity']->id) }}">Manage relationships</a></p>
<section class="panel hero"><h1>{{ $scan['entity']->name }} — conflict analysis</h1><p class="muted">{{ $scan['generated_at'] }} · Read-only analysis of linked records, not remote systems.</p>@if(session('status'))<p role="status">{{ session('status') }}</p>@endif</section>
<h2>Findings ({{ count($scan['findings']) }})</h2>
@forelse($scan['findings'] as $finding)
<section class="panel"><p class="eyebrow">{{ $finding['category']==='conflict'?'Observed mismatch':($finding['category']==='coverage'?'Coverage gap':'Review suggestion') }}</p><h3>{{ $finding['title'] }}</h3><p>{{ $finding['method'] }}</p>
@foreach($finding['records'] as $record)<p>{{ $record['record_type'] }} #{{ $record['record_id'] }} · {{ $record['label'] }} @if(isset($record['previous_label']))· Previous label: {{ $record['previous_label'] }} @endif @if(isset($record['kind']))· {{ $record['source'] }} · {{ $record['kind'] }} · {{ $record['occurred_at'] }} UTC @endif</p>@endforeach
<p><strong>Next step:</strong> {{ $finding['recommendation'] }}</p></section>
@empty<section class="panel"><p>No matching findings. This does not establish consistency or completeness.</p></section>@endforelse
<section class="panel"><h2>Confirmed source comparisons</h2>
@foreach($scan['pairs'] as $pair)<p>{{ $pair->left_type }} #{{ $pair->left_id }} ↔ {{ $pair->right_type }} #{{ $pair->right_id }}</p><form method="post" action="{{ route('conflicts.remove',[$scan['entity']->id,$pair->id]) }}">@csrf @method('DELETE')<button class="secondary">Remove comparison</button></form>@endforeach
@php($sources=collect($scan['links'])->filter(fn($item)=>$item['record']&&in_array($item['link']->record_type,['connection','webhook_source'],true)))
@if($sources->count()>=2)
<form method="post" action="{{ route('conflicts.add',$scan['entity']->id) }}">@csrf
@if($errors->any())<p role="alert">Check source IDs and confirmation.</p>@endif
<p>Choose two linked sources that use the same external event identifier namespace. Only explicitly linked events with exact matching IDs are compared. Equal IDs in unrelated systems do not establish identity.</p>
@foreach(['left','right'] as $side)<label>{{ ucfirst($side) }} source type<select name="{{ $side }}_type"><option value="connection">Polling connection</option><option value="webhook_source">Webhook source</option></select></label><label>{{ ucfirst($side) }} local source ID<input type="number" min="1" required name="{{ $side }}_id"></label>@endforeach
@foreach($sources as $item)<p>{{ $item['link']->record_type }} #{{ $item['link']->record_id }} · {{ $item['record']->label }}</p>@endforeach
<label><input type="checkbox" name="confirm" value="1" required> I confirm both sources use the same event ID namespace and event kinds and timestamps are intended to be comparable.</label><button>Confirm comparison</button></form>
@else<p>Link at least two polling connections or webhook sources to configure a comparison.</p>@endif</section>
<p class="muted">No automatic matching, financial reconciliation or correction. Findings depend on current available linked records and owner assertions. No AI calls.</p>
@endsection
