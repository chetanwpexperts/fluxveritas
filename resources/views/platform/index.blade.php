@extends('portal.layout')
@section('title','Platform admin')
@section('content')
<section class="panel hero"><p class="eyebrow">Platform admin</p><h1>All workspaces</h1>
<p class="muted">You see workspace names, owner emails, plans and counts. Customer records stay private to each workspace.</p></section>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
<div class="grid">
<section class="panel"><strong>Workspaces</strong><p>{{ number_format($totals['workspaces']) }}</p></section>
<section class="panel"><strong>New in 7 days</strong><p>{{ number_format($totals['new_7d']) }}</p></section>
<section class="panel"><strong>Users</strong><p>{{ number_format($totals['users']) }}</p></section>
<section class="panel"><strong>Launch offer places left</strong><p>{{ number_format($totals['offer_left']) }}</p></section>
<section class="panel"><strong>Suspended</strong><p>{{ number_format($totals['suspended']) }}</p></section>
</div>
@if($offerRequests->isNotEmpty())
<section class="panel"><h2>Launch offer requests ({{ $totals['offer_pending'] }})</h2>
<p class="muted">Check each one before approving: a real business name, a real email, not a duplicate. {{ $totals['offer_left'] }} places left.</p>
<table><thead><tr><th scope="col">Workspace</th><th scope="col">Owner</th><th scope="col">Signed up</th><th scope="col">Requested</th></tr></thead><tbody>
@foreach($offerRequests as $r)<tr><td><a href="{{ route('platform.show',$r->id) }}">{{ $r->name }}</a></td><td>{{ $r->owner_email ?? '—' }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('j M Y H:i') }}</td><td>{{ \Illuminate\Support\Carbon::parse($r->offer_requested_at)->format('j M Y H:i') }}</td></tr>@endforeach
</tbody></table></section>
@endif
<section class="panel"><form method="get" action="{{ route('platform.index') }}">
<label>Search name, slug or email<input type="search" name="q" value="{{ $q }}" maxlength="100"></label>
<label>Status<select name="status">@foreach(['all'=>'All','active'=>'Active','suspended'=>'Suspended'] as $value=>$label)<option value="{{ $value }}" @selected($status===$value)>{{ $label }}</option>@endforeach</select></label>
<button>Search</button></form></section>
<section class="panel"><h2>Workspaces</h2>
<table><thead><tr><th scope="col">Workspace</th><th scope="col">Owner</th><th scope="col">Plan</th><th scope="col">Members</th><th scope="col">Created</th><th scope="col">Status</th></tr></thead><tbody>
@forelse($workspaces as $w)
<tr><td><a href="{{ route('platform.show',$w->id) }}">{{ $w->name }}</a><br><small>{{ $w->slug }}</small></td><td>{{ $w->owner_email ?? '—' }}</td><td>{{ $plans[$w->plan]['label'] ?? 'Free' }}@if($w->offer_ends_at)<br><small>Offer until {{ \Illuminate\Support\Carbon::parse($w->offer_ends_at)->format('j M Y') }}</small>@endif</td><td>{{ (int) $w->members }}</td><td>{{ \Illuminate\Support\Carbon::parse($w->created_at)->format('j M Y') }}</td><td>{{ $w->suspended_at ? 'Suspended' : 'Active' }}</td></tr>
@empty
<tr><td colspan="6">No workspaces match.</td></tr>
@endforelse
</tbody></table>
<p>@if($workspaces->previousPageUrl())<a href="{{ $workspaces->previousPageUrl() }}">Previous</a>@endif @if($workspaces->nextPageUrl())<a href="{{ $workspaces->nextPageUrl() }}">Next</a>@endif</p></section>
@endsection
