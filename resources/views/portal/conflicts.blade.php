@extends('portal.layout')
@section('title','Conflict detection')
@section('content')
<section class="panel hero"><p class="eyebrow">OutraQHQ / Decision intelligence</p><h1>Conflict detection</h1><p>Inspect entity relationships and compare explicitly compatible event sources. Findings distinguish observable mismatches from coverage gaps and review suggestions.</p></section>
<section class="panel"><h2>Select entity to analyze</h2>@forelse($entities as $entity)<p><a href="{{ route('conflicts.show',$entity->id) }}">{{ $entity->name }}</a> · {{ $entity->type }}</p>@empty<p>No entities. <a href="{{ route('entities.index') }}">Create an entity first.</a></p>@endforelse
<p>@if($entities->previousPageUrl())<a href="{{ $entities->previousPageUrl() }}">Previous</a>@endif @if($entities->nextPageUrl())<a href="{{ $entities->nextPageUrl() }}">Next</a>@endif</p></section>
@endsection
