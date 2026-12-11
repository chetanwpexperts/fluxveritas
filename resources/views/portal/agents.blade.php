@extends('portal.layout')
@section('title','Agent identities')
@section('content')
<section class="panel"><h1>Agent identities</h1>
<p>Every non-human actor in this workspace acts under its own identity, with a person who is accountable for it. An agent can only act while it is active, its sponsor is an active member, and it holds the scope the action needs. Every attempt, allowed or denied, is recorded in a tamper-evident action ledger.</p>
<p>An agent identity is not a credential, and the other checks on each feature (for example MCP approval) still apply.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">Check the reason and sponsor fields.</p>@endif
<p>Action ledger integrity: @if($integrity['valid'])<strong>verified</strong> ({{ $integrity['entries'] }} entries; detects edited, missing or reordered entries, not removal of the newest ones).@else<strong role="alert">broken at entry {{ $integrity['first_invalid_sequence'] }}</strong>. Investigate before trusting the ledger.@endif</p>
</section>
@forelse($list as $agent)
<section class="panel"><h2>{{ $agent['display_name'] }}</h2>
<p>{{ $agent['kind'] }} · <strong>{{ $agent['status'] }}</strong> · key {{ $agent['agent_key'] }} · registered {{ $agent['created_at'] }}</p>
<p>Scopes: {{ implode(', ', $agent['scopes']) }}</p>
<p>Sponsor: {{ optional($members->firstWhere('id', $agent['sponsor_user_id']))->name ?? 'inactive or removed member' }}@if(!$agent['sponsor_active']) <strong>(not an active member: this agent cannot act)</strong>@endif</p>
@if($agent['status']!=='revoked')
<form method="post" action="{{ route('agents.lifecycle',[$agent['identity'],$agent['status']==='active'?'suspend':'reinstate']) }}">@csrf
<label>Reason<input name="reason" required maxlength="1000"></label>
<button>{{ $agent['status']==='active'?'Suspend':'Reinstate' }}</button></form>
<form method="post" action="{{ route('agents.lifecycle',[$agent['identity'],'revoke']) }}">@csrf
<label>Reason for permanent revocation<input name="reason" required maxlength="1000"></label>
<button>Revoke permanently</button></form>
<form method="post" action="{{ route('agents.sponsor',$agent['identity']) }}">@csrf
<label>New sponsor<select name="sponsor">@foreach($members as $member)<option value="{{ $member->id }}" @selected($member->id===$agent['sponsor_user_id'])>{{ $member->name }}</option>@endforeach</select></label>
<label>Reason<input name="reason" required maxlength="1000"></label>
<button>Change sponsor</button></form>
@endif
<h3>Recent activity</h3>
@forelse($activity[$agent['identity']] as $entry)
<p>#{{ $entry['sequence'] }} · {{ $entry['recorded_at'] }} · {{ $entry['action'] }} ({{ $entry['scope'] }}) · <strong>{{ $entry['decision'] }}</strong>@if($entry['reason']) · {{ str_replace('_',' ',$entry['reason']) }}@endif</p>
@empty
<p>No recorded actions yet.</p>
@endforelse
</section>
@empty
<section class="panel"><h2>No agents yet</h2><p>Agents are created when a feature first acts on its own, for example the first MCP execution request on a connection.</p></section>
@endforelse
@endsection
