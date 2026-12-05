@extends('portal.layout')
@section('title','Business entities')
@section('content')
<section class="panel hero"><p class="eyebrow">OutraQHQ / Decision intelligence</p><h1>Business entities</h1><p>Group records from supported applications around a business project, customer, service or process. Relationships are explicitly confirmed by the owner, not inferred by AI.</p></section>
<section class="panel"><h2>Create entity</h2>@if($errors->any())<p role="alert">Check entity fields.</p>@endif
<form method="post" action="{{ route('entities.create') }}">@csrf<label>Name<input name="name" required maxlength="150"></label><label>Type<select name="type">@foreach($types as $type)<option value="{{ $type }}">{{ ucfirst($type) }}</option>@endforeach</select></label><button>Create entity</button></form></section>
<section class="panel"><h2>Entity catalog</h2>@forelse($entities as $entity)<p><a href="{{ route('entities.show',$entity->id) }}">{{ $entity->name }}</a> · {{ ucfirst($entity->type) }}</p>@empty<p>No business entities yet.</p>@endforelse
<p>@if($entities->previousPageUrl())<a href="{{ $entities->previousPageUrl() }}">Previous</a>@endif @if($entities->nextPageUrl())<a href="{{ $entities->nextPageUrl() }}">Next</a>@endif</p></section>
@endsection
