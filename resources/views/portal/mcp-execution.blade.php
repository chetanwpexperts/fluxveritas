@extends('portal.layout')
@section('title','MCP execution')
@section('content')
<p><a href="{{ route('mcp.index') }}">Back to MCP connections</a> · <a href="{{ route('agents.index') }}">Agent identities and action ledger</a></p>
<section class="panel"><h1>Controlled MCP execution</h1><p>Remote tools may have side effects, even if their names imply read-only behavior. Use least-privilege credentials. Only send data you are authorized to share. Every request requires explicit approval and is never automatically retried.</p>
@if(!$enabled)<p>Execution is disabled by the deployment operator.</p>@endif
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">Check request fields.</p>@endif</section>
@if($enabled)
@foreach($connections as $connection)
<section class="panel"><h2>{{ $connection->endpoint }}</h2>
<form method="post" action="{{ route('mcp.permissions',$connection->id) }}">@csrf
@forelse($connection->tools['names']??[] as $tool)<label><input class="inline-checkbox" type="checkbox" name="tools[]" value="{{ $tool }}" @checked(in_array($tool,$connection->allowed_tools??[],true))> {{ $tool }}</label>@empty<p>Discover tools first.</p>@endforelse
<button>Save permitted tools</button></form>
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
<div class="record-divider"><strong>Run #{{ $run->id }} — {{ $run->tool }}</strong><p>Connection #{{ $run->mcp_connection_id }} · {{ $run->status }} · {{ $run->created_at }}@if($run->ledger_sequence) · action ledger #{{ $run->ledger_sequence }}@endif</p>
<p>Arguments:</p><pre class="wrapped-content">{{ $run->arguments }}</pre>
@if($enabled&&$run->status==='awaiting_approval')<form method="post" action="{{ route('mcp.decide',$run->id) }}">@csrf<button name="approve" value="1">Approve and execute externally</button> <button name="approve" value="0">Reject</button></form>@endif
@if($run->status==='outcome_unknown')<p>Remote effects may have occurred. Verify with the external service before creating another request.</p>@endif
@if($run->result)<p>Untrusted remote result:</p><pre class="wrapped-content">{{ $run->result }}</pre>@endif
@if(!in_array($run->status,['running','awaiting_approval'],true))<form method="post" action="{{ route('mcp.clear',$run->id) }}">@csrf<button>Clear stored arguments and result</button></form>@endif
</div>@empty<p>No execution requests.</p>@endforelse
<p>@if($runs->previousPageUrl())<a href="{{ $runs->previousPageUrl() }}">Previous runs</a>@endif @if($runs->nextPageUrl())<a href="{{ $runs->nextPageUrl() }}">Next runs</a>@endif</p></section>
@endsection
