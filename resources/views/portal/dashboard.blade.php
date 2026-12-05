@extends('portal.layout')
@section('title','Workspace')
@section('content')
<section class="panel"><p class="muted">Organization workspace</p><h1>{{ $organization->name }}</h1><p>Welcome, {{ auth()->user()->name }}. Role: {{ auth()->user()->role }}.</p></section>
<div class="grid">
<section class="panel"><h2>AI providers</h2><p class="muted">Optional customer-owned AI connections.</p>@if(auth()->user()->role === 'owner')<a class="btn" href="{{ route('ai.index') }}">AI settings</a> <a class="btn" href="{{ route('ai.execution') }}">FluxAI</a>@else<p>Managed by your organization owner.</p>@endif</section>
<section class="panel"><h2>Integrations</h2><p class="muted">Connect repositories, signed webhooks and approved REST APIs.</p>@if(auth()->user()->role === 'owner')<a class="btn" href="{{ route('tools.index') }}">Manage integrations</a>@endif</section>
<section class="panel"><h2>Analytics</h2><p class="muted">Observed event counts and activity timeline. No synthetic statistics.</p>@if(\App\Portal\Permissions::allows(auth()->user(),'analytics.read'))<a class="btn" href="{{ route('intelligence.index') }}">Open intelligence</a>@endif</section>
<section class="panel"><h2>Business rules</h2><p class="muted">Configure deterministic conditions and review internal alerts.</p>@if(auth()->user()->role === 'owner')<a class="btn" href="{{ route('rules.index') }}">Manage rules</a>@endif</section>
<section class="panel"><h2>Automation</h2><p class="muted">Rule-triggered internal review workflows and approvals.</p>@if(auth()->user()->role === 'owner')<a class="btn" href="{{ route('workflows.index') }}">Manage workflows</a>@endif</section>
<section class="panel"><h2>FluxMCP</h2><p class="muted">Discover tools from approved remote servers.</p>@if(auth()->user()->role === 'owner')<a class="btn" href="{{ route('mcp.index') }}">MCP connections</a>@endif</section>
<section class="panel"><h2>Members</h2><p class="muted">Organization invitations and account access.</p>@if(\App\Portal\Permissions::allows(auth()->user(),'members.manage'))<a class="btn" href="{{ route('members.index') }}">Manage members</a>@endif</section>
<section class="panel"><h2>Projects and teams</h2><p class="muted">Manage shared projects and assigned tasks.</p><a class="btn" href="{{ route('projects.index') }}">Open projects</a></section>
</div>
@endsection
