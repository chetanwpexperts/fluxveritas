@extends('portal.layout')
@section('title','Workflow diagram')
@section('content')
<p><a href="{{ route('workflows.index') }}">Back to automation</a></p>
<section class="panel hero"><p class="eyebrow">FluxAutomation / Saved workflow</p><h1>{{ $workflow->name }}</h1><p class="muted">{{ $workflow->enabled?'Enabled':'Disabled' }} · {{ $rule->enabled?'Trigger enabled':'Trigger disabled' }}</p></section>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
<div class="workflow-canvas" aria-label="Saved workflow sequence">
<section class="panel workflow-node"><span class="workflow-step">01 · Trigger</span><h2>{{ $rule->name }}</h2><p>New alert from this business rule.</p><p>{{ str_replace('_',' ',$rule->condition) }} · threshold {{ $rule->threshold }} · {{ $rule->window_hours }} hours</p></section>
<div class="workflow-edge" aria-hidden="true">↓</div>
<section class="panel workflow-node"><span class="workflow-step">02 · Decision</span><h2>{{ $workflow->requires_approval?'Owner approval required':'Automatic internal action' }}</h2><p>{{ $workflow->requires_approval?'Rejected runs stop without executing.':'Runs enter the execution queue directly.' }}</p></section>
<div class="workflow-edge" aria-hidden="true">↓</div>
<section class="panel workflow-node"><span class="workflow-step">03 · Action</span><h2>{{ $workflow->action==='create_review_item'?'Create internal review item':'Unsupported action' }}</h2><p>Run history and approvals are available in Automation.</p></section>
</div>
<section class="panel"><a class="btn secondary" href="{{ route('workflows.index') }}">View runs and approvals</a>@if($workflow->enabled)<form class="inline" method="post" action="{{ route('workflows.disable',$workflow->id) }}">@csrf<button>Disable and cancel pending runs</button></form>@endif</section>
@endsection
