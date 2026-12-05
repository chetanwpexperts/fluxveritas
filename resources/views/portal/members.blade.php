@extends('portal.layout')
@section('title','Members')
@section('content')
<p><a href="{{ route('dashboard') }}">Back to workspace</a></p>
<section class="panel"><h1>Organization members</h1><p>Invite new accounts with a single-use code valid for 48 hours. Send the code privately to the intended recipient. Owner access cannot be delegated through invitations.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<form method="post" action="{{ route('members.invite') }}">@csrf
<label>Email<input type="email" name="email" required></label><label>Role<select name="role">@foreach($roles as $role)<option>{{ $role }}</option>@endforeach</select></label><button>Create invitation</button></form></section>
<section class="panel"><h2>Members</h2>@foreach($members as $member)
<p>{{ $member->name }} · {{ $member->email }} · {{ $member->role }} · {{ $member->is_active?'Active':'Inactive' }}</p>
@if($member->id!==auth()->id()&&in_array($member->role,$roles,true))
<form method="post" action="{{ route('members.update',$member->id) }}">@csrf
<label>Role<select name="role">@foreach($roles as $role)<option @selected($member->role===$role)>{{ $role }}</option>@endforeach</select></label>
<label>Status<select name="active"><option value="1" @selected($member->is_active)>Active</option><option value="0" @selected(!$member->is_active)>Inactive</option></select></label><button>Update member</button></form>@endif
@endforeach
<p>@if($members->previousPageUrl())<a href="{{ $members->previousPageUrl() }}">Previous</a>@endif @if($members->nextPageUrl())<a href="{{ $members->nextPageUrl() }}">Next</a>@endif</p></section>
<section class="panel"><h2>Invitations</h2>@foreach($invitations as $invite)<p>{{ $invite->email }} · {{ $invite->role }} · {{ $invite->accepted_at?'Accepted':($invite->revoked_at?'Revoked':($invite->expires_at->isPast()?'Expired':'Pending')) }}</p>
@if(!$invite->accepted_at&&!$invite->revoked_at&&in_array($invite->role,$roles,true))<form method="post" action="{{ route('members.revoke',$invite->id) }}">@csrf<button>Revoke</button></form>@endif @endforeach
<p>@if($invitations->previousPageUrl())<a href="{{ $invitations->previousPageUrl() }}">Previous</a>@endif @if($invitations->nextPageUrl())<a href="{{ $invitations->nextPageUrl() }}">Next</a>@endif</p></section>
<section class="panel"><h2>Membership audit</h2>@foreach($audits as $audit)<p>{{ $audit->created_at }} · {{ $audit->action }} · subject #{{ $audit->subject_id }} · actor #{{ $audit->actor_id }}</p>@endforeach
<p>@if($audits->previousPageUrl())<a href="{{ $audits->previousPageUrl() }}">Previous</a>@endif @if($audits->nextPageUrl())<a href="{{ $audits->nextPageUrl() }}">Next</a>@endif</p></section>
@endsection
