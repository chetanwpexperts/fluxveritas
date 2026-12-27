@extends('portal.layout')
@section('title','Workspace · Platform admin')
@section('content')
<p><a href="{{ route('platform.index') }}">All workspaces</a></p>
<section class="panel hero"><p class="eyebrow">Platform admin</p><h1>{{ $org->name }}</h1>
<p>{{ $org->slug }} · created {{ $org->created_at?->format('j M Y') }} · plan {{ $plans[$plan]['label'] }} · {{ $org->suspended_at ? 'Suspended' : 'Active' }}</p>
@if($org->suspended_at)<p role="alert">Suspended {{ $org->suspended_at }}: {{ $org->suspended_reason }}</p>@endif
@if($own)<p class="muted">This is your own workspace. Change it from its normal settings, not from here.</p>@endif</section>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<section class="panel"><h2>Usage</h2>
@foreach($usage as $key=>[$label,$used])<p>{{ $label }}: {{ number_format($used) }} of {{ number_format($limits[$key]) }}</p>@endforeach</section>
@unless($own)
@if($offerStatus!=='none')
<section class="panel"><h2>Launch offer</h2>
<p>Status: <strong>{{ ['pending'=>'Waiting for your review','active'=>'Active until '.($org->offer_ends_at ? \Illuminate\Support\Carbon::parse($org->offer_ends_at)->format('j M Y') : ''),'rejected'=>'Rejected','ended'=>'Ended'][$offerStatus] }}</strong>@if($org->offer_requested_at) · requested {{ $org->offer_requested_at }}@endif</p>
@if($offerStatus==='pending')
<div class="grid">
<form method="post" action="{{ route('platform.offer.approve',$org->id) }}">@csrf<label>Your password<input type="password" name="current_password" required autocomplete="current-password"></label><button>Approve: Team plan free for {{ \App\Portal\LaunchOffer::months() }} months</button></form>
<form method="post" action="{{ route('platform.offer.reject',$org->id) }}">@csrf<label>Reason<input name="reason" required maxlength="200" placeholder="For example: duplicate or fake sign-up"></label><label>Your password<input type="password" name="current_password" required autocomplete="current-password"></label><button>Reject request</button></form>
</div>
@endif
</section>
@endif
<div class="grid">
<section class="panel"><h2>Plan</h2>
<form method="post" action="{{ route('platform.plan',$org->id) }}">@csrf
<label>Plan<select name="plan">@foreach($plans as $key=>$item)<option value="{{ $key }}" @selected($key===$plan)>{{ $item['label'] }}</option>@endforeach</select></label>
<label>Your password<input type="password" name="current_password" required autocomplete="current-password"></label>
<button>Change plan</button></form></section>
<section class="panel"><h2>{{ $org->suspended_at ? 'Reactivate' : 'Suspend' }}</h2>
@if($org->suspended_at)
<form method="post" action="{{ route('platform.reactivate',$org->id) }}">@csrf
<p class="muted">Members can sign in again and automations resume.</p>
<label>Your password<input type="password" name="current_password" required autocomplete="current-password"></label>
<button>Reactivate workspace</button></form>
@else
<form method="post" action="{{ route('platform.suspend',$org->id) }}">@csrf
<p class="muted">Members cannot use the workspace, AI and automations stop and incoming webhooks are refused. Nothing is deleted.</p>
<label>Reason<input name="reason" required maxlength="200"></label>
<label>Your password<input type="password" name="current_password" required autocomplete="current-password"></label>
<button>Suspend workspace</button></form>
@endif</section>
</div>
@endunless
<section class="panel"><h2>Members</h2>
<table><thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Email verified</th><th scope="col">Status</th>@unless($own)<th scope="col">Change</th>@endunless</tr></thead><tbody>
@foreach($members as $m)
<tr><td>{{ $m->name }}</td><td>{{ $m->email }}</td><td>{{ $m->role }}</td><td>{{ $m->email_verified_at ? 'Yes' : 'No' }}</td><td>{{ $m->is_active ? 'Active' : 'Suspended' }}</td>
@unless($own)<td><form method="post" action="{{ route('platform.user',[$org->id,$m->id]) }}">@csrf
<input type="hidden" name="active" value="{{ $m->is_active ? 0 : 1 }}">
<label>Reason<input name="reason" required maxlength="200"></label>
<label>Your password<input type="password" name="current_password" required autocomplete="current-password"></label>
<button>{{ $m->is_active ? 'Suspend account' : 'Reactivate account' }}</button></form></td>@endunless</tr>
@endforeach
</tbody></table>
<p>@if($members->previousPageUrl())<a href="{{ $members->previousPageUrl() }}">Previous</a>@endif @if($members->nextPageUrl())<a href="{{ $members->nextPageUrl() }}">Next</a>@endif</p></section>
<section class="panel"><h2>Admin history</h2>
@forelse($actions as $a)<p>{{ $a->created_at }} · {{ str_replace('_',' ',$a->action) }}@if($a->target_user_id) · account #{{ $a->target_user_id }}@endif @if($a->detail) · {{ $a->detail }}@endif · by {{ $a->admin_email ?? 'server console' }}</p>@empty<p>No admin actions yet.</p>@endforelse</section>
@endsection
