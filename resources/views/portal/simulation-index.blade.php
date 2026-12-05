@extends('portal.layout')
@section('title','Impact simulator')
@section('content')
<section class="panel hero"><p class="eyebrow">OutraQHQ / Decision intelligence</p><h1>Business impact simulator</h1><p>Compare alternative decisions against an active business goal using current observed records and your explicit assumptions. No predicted probabilities, external calls or automatic actions.</p></section>
<section class="panel"><h2>Select a goal</h2>@forelse($items as $goal)<p><a href="{{ route('simulation.show',$goal->id) }}">{{ $goal->title }}</a> · Target {{ $goal->target }}</p>@empty<p>No active goals. <a href="{{ route('goals.index') }}">Create a business goal first.</a></p>@endforelse
<p>@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif @if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif</p></section>
@endsection
