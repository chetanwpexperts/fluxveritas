@extends('portal.layout')
@section('title','Integration marketplace')
@section('content')
<section class="panel hero"><p class="eyebrow">Integrations / Discover</p><h1>Connect your business tools</h1><p class="muted">Bring events from your existing applications into one workspace. AI is optional. Each connector has its own permissions and setup requirements.</p><a class="btn secondary" href="{{ route('tools.index') }}">Manage connections</a> <a class="btn secondary" href="{{ route('mapping.index') }}">Data mapping lab</a></section>
<form class="panel marketplace-filters" method="get" action="{{ route('marketplace.index') }}">
<label>Search integrations<input name="q" value="{{ $q }}" maxlength="100" placeholder="Search GitHub, payments, databases…"></label>
<label>Category<select name="category"><option value="">All categories</option>@foreach($categories as $item)<option @selected($category===$item)>{{ $item }}</option>@endforeach</select></label>
<label>Availability<select name="status"><option value="">All statuses</option><option value="ready" @selected($status==='ready')>Available</option><option value="restricted" @selected($status==='restricted')>Operator approval required</option><option value="planned" @selected($status==='planned')>Planned</option></select></label>
<button>Search</button><a href="{{ route('marketplace.index') }}">Clear</a></form>
<p class="muted">{{ $entries->count() }} integrations shown · Saved connections do not guarantee successful synchronization.</p>
<div class="grid marketplace-grid">
@forelse($entries as $entry)
<article class="panel module-card">
<div class="marketplace-heading"><span class="module-mark" aria-hidden="true">{{ $entry['mark'] }}</span><span class="marketplace-status">{{ ['ready'=>'Available','restricted'=>'Approval required','planned'=>'Planned'][$entry['status']] }}</span></div>
<h2>{{ $entry['name'] }}</h2><small>{{ $entry['category'] }}</small><p>{{ $entry['description'] }}</p>
@if($entry['route'])
<small>{{ $entry['count'] }} saved connections in this workspace</small>
<details><summary>Setup requirements</summary><p>{{ $entry['requirements'] }}</p>@if($entry['status']==='restricted')<p>Contact the deployment operator to approve an endpoint before setup.</p>@endif</details>
<a class="btn {{ $entry['status']==='restricted'?'secondary':'' }}" href="{{ in_array($entry['id'],['github','gitlab','rest'],true)?route('tools.setup',$entry['id']):route($entry['route'],$entry['params']) }}">{{ $entry['status']==='restricted'?'View requirements & connections':'Set up / manage' }}</a>
@else
<small>Not available yet. No native connector has been released.</small>
@endif
</article>
@empty
<section class="panel"><h2>No matching integrations</h2><p>Try another search or clear the filters.</p></section>
@endforelse
</div>
@endsection
