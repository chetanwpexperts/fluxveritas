@extends('portal.layout')
@section('title','Overview')
@section('content')
<section class="panel hero"><p class="eyebrow muted">Organization workspace</p><h1>{{ $organization->name }}</h1><p>Welcome, {{ auth()->user()->name }}. Connect your tools, understand activity and manage your projects from one workspace.</p><p class="muted">Your workspace works without an AI subscription. No fabricated activity or individual performance scores.</p></section>
<p><a class="btn secondary" href="{{ route('dashboard.preferences') }}">Customize dashboard</a> <a class="btn secondary" href="{{ route('reports.index') }}">Reports</a></p>
@if(in_array('projects',$display['sections'],true))
<div class="grid metric-grid">@foreach($metrics as $metric)<section class="panel metric"><div class="metric-label">{{ $metric['label'] }}</div><div class="metric-number">{{ number_format($metric['value']) }}</div><div class="muted">{{ $metric['detail'] }}</div></section>@endforeach</div>
@endif
@include('portal.command-center')
@if(in_array('modules',$display['sections'],true))
<h2 class="section-title">Your workspace</h2>
@php
$user=auth()->user();$owner=$user->role==='owner';
$modules=[
['Business entities','◇','Relate source records across applications.','entities.index',$owner],
['Business goals','◎','Define measurable targets and record progress.','goals.index',$owner],
['Business memory','▤','Record decisions and review historical evidence.','memory.index',$owner],
['Evidence center','◎','Inspect supporting records and evidence-backed review guidance.','evidence.index',true],
['Business assistant','✧','Ask supported questions about your workspace without AI.','assistant.index',true],
['Projects & teams','▤','Manage shared projects and assigned tasks.','projects.index',true],
['Intelligence','◫','Observed event counts and activity timeline.','intelligence.index',\App\Portal\Permissions::allows($user,'analytics.read')],
['Marketplace','▧','Discover and configure supported application connectors.','marketplace.index',$owner],
['Integrations','◇','Connect repositories, webhooks and approved REST APIs.','tools.index',$owner],
['Business rules','⚑','Configure deterministic conditions and review internal alerts.','rules.index',$owner],
['Automation','⇄','Rule-triggered internal review workflows and approvals.','workflows.index',$owner],
['AI Summaries','✧','Generate optional aggregate summaries using your own API account.','ai.execution',$owner],
['AI settings','⚙','Configure customer-owned AI providers.','ai.index',$owner],
['MCP Integrations','⌘','Discover and explicitly authorize remote tools.','mcp.index',$owner],
['Members','♙','Organization invitations and account access.','members.index',\App\Portal\Permissions::allows($user,'members.manage')],
['Account security','◈','Email verification and session management.','account.security',true]
];
@endphp
<div class="grid">@foreach($modules as [$name,$icon,$description,$route,$allowed])@if($allowed)<section class="panel module-card"><span class="module-mark" aria-hidden="true">{{ $icon }}</span><h2>{{ $name }}</h2><p class="muted">{{ $description }}</p><a class="btn secondary" href="{{ route($route) }}">Open {{ $name }}</a></section>@endif @endforeach</div>
@endif
@endsection
