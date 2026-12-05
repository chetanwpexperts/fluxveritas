@extends('portal.layout')
@section('title','Configure automation template')
@section('content')
<p><a href="{{ route('workflows.templates') }}">All templates</a></p>
<section class="panel hero"><p class="eyebrow">FluxAutomation / Configure</p><h1>{{ $template['name'] }}</h1><p class="muted">{{ $template['description'] }}</p></section>
<form method="post" action="{{ route('workflows.templates.install',$key) }}">@csrf
<section class="panel"><h2>Trigger settings</h2>
@if($errors->any())<p role="alert">Check your template settings and confirmation.</p>@endif
<label>Automation name<input name="name" required maxlength="120" value="{{ old('name',$template['name']) }}"></label>
<label>Evaluation window (hours)<input type="number" name="window_hours" min="1" max="168" required value="{{ old('window_hours',$template['window_hours']) }}"></label>
<label>Threshold<input type="number" name="threshold" min="1" max="100000" required value="{{ old('threshold',$template['threshold']) }}"></label>
<p>Condition: {{ $template['condition']==='event_below'?'Observed event count below threshold':($template['condition']==='sync_failed'?'Failed synchronization attempts at or above threshold':'Observed event count at or above threshold') }}.</p>
<p>Source: {{ $template['source_type']??'All polling connections' }} · Event type: {{ $template['event_kind']??'Any applicable type' }}</p>
<p class="muted">Counts include only stored records in this workspace. Missing data may reflect an unconfigured connection, disabled worker or quiet source.</p></section>
<div class="workflow-canvas">
<section class="panel workflow-node"><span class="workflow-step">01 · Trigger</span><h2>New matching rule alert</h2><p>Evaluated by the existing rule engine. Only a transition into a matched condition creates a new alert.</p></section>
<div class="workflow-edge" aria-hidden="true">↓</div>
<section class="panel workflow-node"><span class="workflow-step">02 · Decision</span><h2>Owner approval required</h2><p>Approve or reject every run before it executes.</p></section>
<div class="workflow-edge" aria-hidden="true">↓</div>
<section class="panel workflow-node"><span class="workflow-step">03 · Action</span><h2>Create internal review item</h2><p>No external actions or paid API calls.</p></section>
</div>
<section class="panel"><h2>Activate template</h2><p>Installation creates one enabled rule and one workflow in your workspace. The next evaluation can generate an alert even if no events have been imported yet. Nothing executes immediately.</p><label><input type="checkbox" name="confirm" value="1" required> I have reviewed the trigger and want to activate this automation.</label><button>Activate automation</button> <a href="{{ route('workflows.templates') }}">Cancel</a></section>
</form>
@endsection
