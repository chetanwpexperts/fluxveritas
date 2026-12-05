@extends('portal.layout')
@section('title','Business rules')
@section('content')
<p><a href="{{ route('dashboard') }}">Back to workspace</a></p>
<section class="panel"><h1>Business rules and alerts</h1><p>Deterministic conditions on observed events and failed sync runs. No AI or external messages. A new alert is created when a condition changes from not matched to matched; acknowledge does not reset the condition.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">Check rule fields.</p>@endif
<form method="post" action="{{ route('rules.create') }}">@csrf
<label>Rule name<input name="name" required maxlength="120"></label>
<label>Condition<select name="condition"><option value="event_at_least">Observed event count at least threshold</option><option value="event_below">Observed event count below threshold</option><option value="sync_failed">Failed sync runs at least threshold</option></select></label>
<label>Source (event conditions only)<select name="source_type"><option value="">All</option>@foreach(['github','gitlab','rest','webhook'] as $s)<option>{{ $s }}</option>@endforeach</select></label>
<label>Event type (optional, event conditions only)<input name="event_kind" placeholder="task.completed"></label>
<label>Rolling window (hours)<input name="window_hours" type="number" min="1" max="168" value="24" required></label>
<label>Threshold<input name="threshold" type="number" min="1" max="100000" value="1" required></label>
<button>Create rule</button></form></section>
<section class="panel"><h2>Rules</h2><p>Evaluated every 15 minutes when the scheduler runs; imported data may be incomplete. Up to 50 rules per organization.</p>
@forelse($rules as $rule)
<div style="border-top:1px solid #ddd;padding:12px 0"><strong>{{ $rule->name }}</strong><p>{{ $rule->condition }} · {{ $rule->threshold }} in {{ $rule->window_hours }}h · {{ $rule->enabled?'Enabled':'Disabled' }} · {{ $rule->last_matched?'Matched':'Not matched / not evaluated' }}</p><p>Last evaluation: {{ $rule->last_evaluated_at??'Never' }}</p>
<form method="post" action="{{ route('rules.evaluate',$rule->id) }}">@csrf<button>Evaluate now</button></form>
<form method="post" action="{{ route('rules.toggle',$rule->id) }}">@csrf<input type="hidden" name="enabled" value="{{ $rule->enabled?0:1 }}"><button>{{ $rule->enabled?'Disable':'Enable' }}</button></form>
<form method="post" action="{{ route('rules.remove',$rule->id) }}">@csrf @method('DELETE')<button>Delete rule and alerts</button></form></div>
@empty<p>No rules configured.</p>@endforelse
<p>@if($rules->previousPageUrl())<a href="{{ $rules->previousPageUrl() }}">Previous rules</a>@endif @if($rules->nextPageUrl())<a href="{{ $rules->nextPageUrl() }}">Next rules</a>@endif</p></section>
<section class="panel"><h2>Alert center</h2>@forelse($alerts as $alert)
<div style="border-top:1px solid #ddd;padding:12px 0"><strong>{{ $alert->rule_name }}</strong><p>Observed {{ $alert->observed_count }} · threshold {{ $alert->threshold }} · {{ $alert->window_start }} to {{ $alert->window_end }} UTC</p>
@if($alert->acknowledged_at)<p>Acknowledged</p>@else<form method="post" action="{{ route('rules.ack',$alert->id) }}">@csrf<button>Acknowledge</button></form>@endif</div>
@empty<p>No alerts.</p>@endforelse
<p>@if($alerts->previousPageUrl())<a href="{{ $alerts->previousPageUrl() }}">Previous alerts</a>@endif @if($alerts->nextPageUrl())<a href="{{ $alerts->nextPageUrl() }}">Next alerts</a>@endif</p></section>
@endsection
