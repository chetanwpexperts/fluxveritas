@extends('portal.layout')
@section('title','Business decision')
@section('content')
<p><a href="{{ route('memory.index') }}">Back to business memory</a></p>
<section class="panel hero"><h1>{{ $decision->title }}</h1><p>{{ $decision->status==='open'?'Awaiting review':'Reviewed' }}</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
<h2>Decision rationale</h2><p>{{ $decision->rationale }}</p><h2>Intended outcome</h2><p>{{ $decision->intended_outcome }}</p>
@if($decision->review_due_date)<p>Review due {{ $decision->review_due_date->toDateString() }}</p>@endif</section>
<section class="panel"><h2>Original evidence</h2>@include('portal.memory-snapshot',['snapshot'=>$decision->evidence_snapshot])</section>
@if($review)
<section class="panel"><h2>Outcome review</h2><p>Owner-reported outcome: {{ str_replace('_',' ',$review->outcome) }}</p><p>{{ $review->notes }}</p><h3>Evidence at review</h3>@include('portal.memory-snapshot',['snapshot'=>$review->evidence_snapshot])</section>
@else
<form class="panel" method="post" action="{{ route('memory.review',$decision->id) }}">@csrf
<h2>Record outcome</h2><p class="muted">This is a one-time review. Your assessment is not an automatically verified causal result. A fresh evidence check is captured separately.</p>
@if($errors->any())<p role="alert">Check the outcome and notes.</p>@endif
<label>Outcome<select name="outcome"><option value="unknown">Unknown</option><option value="achieved">Achieved</option><option value="partial">Partially achieved</option><option value="not_achieved">Not achieved</option></select></label>
<label>Review notes<textarea name="notes" required maxlength="4000">{{ old('notes') }}</textarea></label><button>Record final review</button></form>
@endif
@endsection
