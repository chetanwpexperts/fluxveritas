@extends('portal.layout')
@section('title','Business memory')
@section('content')
<section class="panel hero"><p class="eyebrow">OutraQHQ / Decision intelligence</p><h1>Business memory</h1><p>Retain the reasoning, observed evidence and eventual outcomes of business decisions. Owner-only journal. Nothing is executed automatically.</p><a class="btn" href="{{ route('evidence.index') }}">Record a decision from evidence</a></section>
<section class="panel"><h2>Decision history</h2>
@forelse($decisions as $decision)<p><a href="{{ route('memory.show',$decision->id) }}">{{ $decision->title }}</a> · {{ $decision->status==='open'?'Awaiting review':'Reviewed' }}<br><small>Captured {{ $decision->captured_at }} UTC @if($decision->review_due_date) · Review due {{ $decision->review_due_date->toDateString() }} @endif</small></p>
@empty<p>No recorded decisions.</p>@endforelse
<p>@if($decisions->previousPageUrl())<a href="{{ $decisions->previousPageUrl() }}">Previous</a>@endif @if($decisions->nextPageUrl())<a href="{{ $decisions->nextPageUrl() }}">Next</a>@endif</p></section>
@endsection
