@extends('portal.layout')
@section('title','MCP execution')
@section('content')
<p><a href="{{ route('mcp.index') }}">Back to MCP connections</a> · <a href="{{ route('agents.index') }}">Agent identities and action ledger</a></p>
<section class="panel"><h1>Controlled MCP execution</h1><p>Remote tools may have side effects, even if their names imply read-only behavior. Use least-privilege credentials. Only send data you are authorized to share. Every request requires explicit approval and is never automatically retried.</p>
@if(!$enabled)<p>Execution is disabled by the deployment operator.</p>@endif
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">Check request fields.</p>@endif
@if($paceWarning)<p role="alert" class="pace-warning">{{ $paceWarning }}</p>@endif</section>
@if($enabled)
@foreach($connections as $connection)
<section class="panel"><h2>{{ $connection->endpoint }}</h2>
<form method="post" action="{{ route('mcp.permissions',$connection->id) }}">@csrf
<p class="muted">Allow only the tools you need, and set how risky each one is. High-risk requests need an extra confirmation. Low-risk requests can skip the second click if you turn that on below.</p>
@forelse(array_values($connection->tools['names']??[]) as $index=>$tool)<div class="tool-row"><label><input class="inline-checkbox" type="checkbox" name="tools[]" value="{{ $tool }}" @checked(in_array($tool,$connection->allowed_tools??[],true))> {{ $tool }}</label>
<label>Risk<select name="risk[{{ $index }}]">@foreach(\App\FluxMcp\RiskPolicy::LEVELS as $level)<option value="{{ $level }}" @selected(\App\FluxMcp\RiskPolicy::level($connection,$tool)===$level)>{{ \App\FluxMcp\RiskPolicy::label($level) }}</option>@endforeach</select></label></div>@empty<p>Discover tools first.</p>@endforelse
<input type="hidden" name="auto_run_low" value="0"><label class="checkbox"><input type="checkbox" name="auto_run_low" value="1" @checked($connection->auto_run_low)> Low-risk tools run on my request without a second approval click</label>
<button>Save permitted tools and risk levels</button></form>
@if($connection->allowed_tools)
<form method="post" action="{{ route('mcp.request',$connection->id) }}">@csrf
<label>Tool<select name="tool">@foreach($connection->allowed_tools as $tool)<option>{{ $tool }}</option>@endforeach</select></label>
<label>Arguments (JSON object)<textarea name="arguments" required maxlength="8192">{}</textarea></label>
<button>Prepare execution request</button></form>@endif</section>
@endforeach
<p>@if($connections->previousPageUrl())<a href="{{ $connections->previousPageUrl() }}">Previous connections</a>@endif @if($connections->nextPageUrl())<a href="{{ $connections->nextPageUrl() }}">Next connections</a>@endif</p>
@endif
<section class="panel"><h2>Execution history</h2>
@forelse($runs as $run)
@php($summary=\App\FluxMcp\RiskPolicy::describe($run->tool,$endpoints[$run->mcp_connection_id]??'',$run->arguments))
<div class="record-divider"><p><span class="risk-badge risk-{{ $run->risk ?? 'medium' }}">{{ \App\FluxMcp\RiskPolicy::label($run->risk) }}</span> <strong>{{ $summary['action'] }}</strong></p>
@if($summary['details'])<ul class="plain-list">@foreach($summary['details'] as $detail)<li>{{ $detail }}</li>@endforeach @if($summary['more'])<li>and {{ $summary['more'] }} more values (see full arguments)</li>@endif</ul>@else<p class="muted">No arguments.</p>@endif
<p><small>{{ str_replace('_',' ',$run->status) }} · requested {{ $run->created_at }}@if($run->auto_approved) · ran under your low-risk policy @endif @if($run->ledger_sequence) · action ledger #{{ $run->ledger_sequence }}@endif · run #{{ $run->id }}</small></p>
<details><summary>Full arguments</summary><pre class="wrapped-content">{{ $run->arguments }}</pre></details>
@if($enabled&&$run->status==='awaiting_approval')<form method="post" action="{{ route('mcp.decide',$run->id) }}">@csrf
@if($run->risk==='high')<label class="checkbox"><input type="checkbox" name="acknowledge" value="1"> I have read this high-risk request and want it to run</label>@endif
<button name="approve" value="1">Approve and run</button> <button name="approve" value="0" class="secondary">Reject</button></form>@endif
@if($run->status==='outcome_unknown')<p>Remote effects may have occurred. Verify with the external service before creating another request.</p>@endif
@if($run->result)<p>Untrusted remote result:</p><pre class="wrapped-content">{{ $run->result }}</pre>@endif
@if(!in_array($run->status,['running','awaiting_approval'],true))<form method="post" action="{{ route('mcp.clear',$run->id) }}">@csrf<button>Clear stored arguments and result</button></form>@endif
</div>@empty<p>No execution requests.</p>@endforelse
<p>@if($runs->previousPageUrl())<a href="{{ $runs->previousPageUrl() }}">Previous runs</a>@endif @if($runs->nextPageUrl())<a href="{{ $runs->nextPageUrl() }}">Next runs</a>@endif</p></section>
@endsection
