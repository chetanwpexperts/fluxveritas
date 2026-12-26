@extends('portal.layout')
@section('title','AI control')
@section('content')
<section class="panel"><h1>AI control</h1>
<p>One switch to stop every AI and automation action in this workspace: MCP tool calls, automation workflows and AI summaries.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">Add a short reason and tick the confirmation box.</p>@endif
@if($state)
<p class="pause-state paused"><strong>Paused</strong> since {{ $state['paused_at'] }} UTC by {{ $state['by'] ?? 'a former member' }}. Reason: {{ $state['reason'] }}</p>
<p>While paused, nothing new runs. Alerts and requests are still recorded and wait here. You can still reject pending requests.</p>
<form method="post" action="{{ route('control.resume') }}">@csrf
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required> I have checked what caused the pause</label>
<button>Resume AI and automation</button></form>
@else
<p class="pause-state running"><strong>Running.</strong> AI and automation can act, within each feature's own permissions and approvals.</p>
<form method="post" action="{{ route('control.pause') }}">@csrf
<label>Reason (shown to your team)<input name="reason" required maxlength="200" placeholder="Example: unexpected refunds, checking the billing connection"></label>
<label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Stop all AI and automation now</label>
<button class="danger">Pause all AI</button></form>
@endif
</section>
<section class="panel"><h2>History</h2>
@forelse($history as $event)
<p>{{ $event->created_at }} UTC · <strong>{{ $event->action === 'pause' ? 'Paused' : 'Resumed' }}</strong> by {{ $event->actor ?? 'a former member' }}@if($event->reason) · {{ $event->reason }}@endif</p>
@empty
<p class="muted">Never paused.</p>
@endforelse
</section>
@endsection
