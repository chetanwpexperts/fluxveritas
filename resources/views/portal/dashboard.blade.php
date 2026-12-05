@extends('portal.layout')
@section('title','Workspace')
@section('content')
<section class="panel"><p class="muted">Organization workspace</p><h1>{{ $organization->name }}</h1><p>Welcome, {{ auth()->user()->name }}. Role: {{ auth()->user()->role }}.</p></section>
<div class="grid">
<section class="panel"><h2>AI providers</h2><p class="muted">Optional customer-owned AI connections.</p>@if(auth()->user()->role === 'owner')<a class="btn" href="{{ route('ai.index') }}">AI settings</a>@else<p>Managed by your organization owner.</p>@endif</section>
<section class="panel"><h2>Integrations</h2><p class="muted">Read-only GitHub commit import is available.</p>@if(auth()->user()->role === 'owner')<a class="btn" href="{{ route('tools.index') }}">Manage integrations</a>@endif</section>
<section class="panel"><h2>Analytics</h2><p class="muted">No verified activity imported yet. No synthetic statistics.</p></section>
</div>
@endsection
