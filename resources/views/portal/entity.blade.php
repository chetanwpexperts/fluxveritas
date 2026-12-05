@extends('portal.layout')
@section('title','Entity relationships')
@section('content')
<p><a href="{{ route('entities.index') }}">Back to entities</a> · <a href="{{ route('conflicts.show',$entity->id) }}">Analyze conflicts</a></p>
<section class="panel hero"><p class="eyebrow">{{ $entity->type }}</p><h1>{{ $entity->name }}</h1><p>Owner-confirmed relationships to existing workspace records. No external data is modified.</p>@if(session('status'))<p role="status">{{ session('status') }}</p>@endif</section>
<section class="panel"><h2>Linked records</h2>
@forelse($links as $item)
@php($link=$item['link'])
@php($record=$item['record'])
<p><strong>{{ $record?->label??$link->label_at_link }}</strong> · {{ str_replace('_',' ',$link->record_type) }} #{{ $link->record_id }} · {{ str_replace('_',' ',$link->relationship) }}<br>
<small>Linked {{ $link->created_at }} UTC · {{ $record?'Record available':'Source record unavailable; historical label only' }}</small>
@if($record && isset($record->source))<br><small>{{ $record->source }} · {{ $record->kind }} · {{ $record->occurred_at }} UTC</small>@endif</p>
<form method="post" action="{{ route('entities.unlink',[$entity->id,$link->id]) }}">@csrf @method('DELETE')<button class="secondary">Remove relationship</button></form>
@empty<p>No relationships yet.</p>@endforelse</section>
<section class="panel"><h2>Find a source record</h2><form method="get" action="{{ route('entities.show',$entity->id) }}"><label>Record type<select name="record_type">@foreach($types as $option)<option value="{{ $option }}" @selected($option===$type)>{{ str_replace('_',' ',$option) }}</option>@endforeach</select></label><label>Exact local record ID (optional)<input type="number" name="record_id" min="1" value="{{ $recordId }}"></label><button>Find records</button></form>
<p class="muted">Shows up to 25 latest matching records. IDs refer to local records, not external application IDs.</p>
@if($errors->any())<p role="alert">Check the selected record and confirmation.</p>@endif
@forelse($candidates as $candidate)
<form method="post" action="{{ route('entities.link',$entity->id) }}">@csrf
<input type="hidden" name="record_type" value="{{ $type }}"><input type="hidden" name="record_id" value="{{ $candidate->id }}">
<p><strong>{{ $candidate->label }}</strong> · #{{ $candidate->id }} @if(isset($candidate->source))· {{ $candidate->source }} · {{ $candidate->kind }} · {{ $candidate->occurred_at }} UTC @endif</p>
<label>Relationship<select name="relationship">@foreach($relationships as $relationship)<option value="{{ $relationship }}">{{ str_replace('_',' ',$relationship) }}</option>@endforeach</select></label><label><input type="checkbox" name="confirm" value="1" required> I confirm this relationship.</label><button>Link record</button></form>
@empty<p>No matching source records.</p>@endforelse
</section>
@endsection
