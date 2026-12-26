@extends('portal.layout')
@section('title','Automation workflows')
@section('content')
<p><a href="{{ route('dashboard') }}">Back to workspace</a></p>
<section class="panel"><h1>Business Automation</h1><p><a class="btn" href="{{ route('workflows.builder') }}">Open visual workflow builder</a> <a class="btn secondary" href="{{ route('workflows.templates') }}">Browse automation templates</a></p><p>Trigger internal review items from new rule alerts. No AI or external actions. Approval is required unless explicitly disabled for this internal action.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">Check workflow fields.</p>@endif
@if($paceWarning)<p role="alert" class="pace-warning">{{ $paceWarning }}</p>@endif
<form method="post" action="{{ route('workflows.create') }}">@csrf
<label>Name<input name="name" required maxlength="120"></label>
<label>Trigger rule<select name="business_rule_id" required>@foreach($rules as $rule)<option value="{{ $rule->id }}">{{ $rule->name }}</option>@endforeach</select></label>
<label>Action<select name="action"><option value="create_review_item">Create internal review item</option></select></label>
<label>Approval<select name="requires_approval"><option value="1">Require owner approval</option><option value="0">Execute automatically</option></select></label>
<button>Create workflow</button></form></section>
<section class="panel"><h2>Workflows</h2>@forelse($workflows as $w)<p>{{ $w->name }} — {{ $w->enabled?'Enabled':'Disabled' }} · <a href="{{ route('workflows.diagram',$w->id) }}">View diagram</a></p>
@if($w->enabled)<form method="post" action="{{ route('workflows.disable',$w->id) }}">@csrf<button>Disable and cancel pending runs</button></form>@endif
@empty<p>No workflows.</p>@endforelse
<p>@if($workflows->previousPageUrl())<a href="{{ $workflows->previousPageUrl() }}">Previous</a>@endif @if($workflows->nextPageUrl())<a href="{{ $workflows->nextPageUrl() }}">Next</a>@endif</p></section>
<section class="panel"><h2>Execution history</h2>@forelse($runs as $run)<p><strong>{{ $runLabels[$run->id]->workflow_name ?? ('Workflow #'.$run->workflow_id) }}</strong> · triggered by alert “{{ $runLabels[$run->id]->rule_name ?? ('#'.$run->business_alert_id) }}”@if(!empty($runLabels[$run->id]->alert_at)) at {{ $runLabels[$run->id]->alert_at }} UTC @endif · {{ str_replace('_',' ',$run->status) }} <small>(run #{{ $run->id }})</small></p>
@if($run->status==='awaiting_approval'&&isset($runLabels[$run->id]))@php($why=$runLabels[$run->id])<p class="approval-why"><span class="risk-badge risk-low">Low risk · internal only</span> If approved: <strong>{{ \App\FluxAutomation\ActionRegistry::ACTIONS[$why->action] ?? 'run the workflow action' }}</strong>. Why: rule “{{ $why->rule_name }}” saw {{ $why->observed_count }} {{ $why->condition==='sync_failed'?'failed syncs':'events' }} in {{ $why->window_hours }}h ({{ str_contains((string)$why->condition,'below')?'below':'at or above' }} the threshold of {{ $why->threshold }}). Nothing outside OutraqHQ changes.</p>@endif
@if($run->status==='awaiting_approval')<form method="post" action="{{ route('workflows.decide',$run->id) }}">@csrf<button name="approve" value="1">Approve</button> <button name="approve" value="0">Reject</button></form>@endif
@empty<p>No runs.</p>@endforelse
<p>@if($runs->previousPageUrl())<a href="{{ $runs->previousPageUrl() }}">Previous</a>@endif @if($runs->nextPageUrl())<a href="{{ $runs->nextPageUrl() }}">Next</a>@endif</p></section>
<section class="panel"><h2>Internal review queue</h2>@forelse($items as $item)<p>Review: {{ $runLabels[$item->workflow_run_id]->workflow_name ?? ('Run #'.$item->workflow_run_id) }}@if(!empty($runLabels[$item->workflow_run_id]->rule_name)) — alert “{{ $runLabels[$item->workflow_run_id]->rule_name }}”@endif · {{ $item->completed_at?'Completed':'Open' }} <small>(review #{{ $item->id }})</small></p>
@if(!$item->completed_at)<form method="post" action="{{ route('workflows.complete',$item->id) }}">@csrf<button>Mark reviewed</button></form>@endif
@empty<p>No review items.</p>@endforelse
<p>@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif @if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif</p></section>
@endsection
