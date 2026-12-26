@extends('portal.layout')
@section('title','Visual workflow builder')
@section('content')
<p><a href="{{ route('workflows.index') }}">Back to automation</a> · <a href="{{ route('workflows.templates') }}">Browse templates</a></p>
<section class="panel hero"><p class="eyebrow">Business Automation / Builder</p><h1>Build an automation</h1><p class="muted">Configure a trigger, an approval policy and an internal action. Preview the exact execution path before saving.</p></section>
@if($rules->isEmpty())
<section class="panel"><h2>Create a trigger first</h2><p>A workflow starts when a business rule creates a new alert.</p><a class="btn" href="{{ route('rules.index') }}">Create a business rule</a></section>
@else
<form method="post" action="{{ route('workflows.create') }}" id="workflow-builder">
@csrf
<input type="hidden" name="visual_builder" value="1">
<section class="panel">
<h2>Workflow settings</h2>
@if($errors->any())<p role="alert">Check the workflow name, trigger and approval settings.</p>@endif
<label>Workflow name<input name="name" maxlength="120" required value="{{ old('name') }}" placeholder="Review failed integrations"></label>
</section>
<div class="workflow-canvas" aria-label="Workflow sequence">
<section class="panel workflow-node"><span class="workflow-step">01 · Trigger</span><h2>New business alert</h2>
<label>Business rule<select name="business_rule_id" id="builder-rule" required>
@foreach($rules as $rule)<option value="{{ $rule->id }}" @selected((string)old('business_rule_id')===(string)$rule->id) data-enabled="{{ $rule->enabled?'yes':'no' }}">{{ $rule->name }}{{ $rule->enabled?'':' (disabled)' }}</option>@endforeach
</select></label><p class="muted" id="builder-rule-note">Starts on a new alert, not every matching event.</p><a href="{{ route('rules.index') }}">Manage rules</a></section>
<div class="workflow-edge" aria-hidden="true">↓</div>
<section class="panel workflow-node"><span class="workflow-step">02 · Decision</span><h2>Approval policy</h2>
<label>Before executing<select name="requires_approval" id="builder-approval"><option value="1" @selected((string)old('requires_approval','1')==='1')>Require owner approval</option><option value="0" @selected((string)old('requires_approval','1')==='0')>Automatic internal action</option></select></label>
<p id="builder-approval-note">An owner must approve the run before it executes. Rejected runs stop here.</p></section>
<div class="workflow-edge" aria-hidden="true">↓</div>
<section class="panel workflow-node"><span class="workflow-step">03 · Action</span><h2>Create internal review item</h2><input type="hidden" name="action" value="create_review_item"><p>Create one review item for each new alert after the approval policy is satisfied.</p><p class="muted">No external writes, AI requests or messages.</p></section>
</div>
<section class="panel"><h2>Review and activate</h2><p>Saving activates this workflow for future alerts only. It does not execute the workflow immediately.</p><p role="status" id="builder-preview">New alert → owner approval → review item</p><button>Create workflow</button> <a href="{{ route('workflows.index') }}">Cancel</a></section>
</form>
<script src="{{ \App\Portal\AssetVersion::url('js/workflow-builder.js') }}" defer></script>
@endif
@endsection
