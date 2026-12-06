@extends('portal.layout')
@section('title','MCP Integrations')
@section('content')
<p><a href="{{ route('dashboard') }}">Back to workspace</a></p>
<section class="panel"><h1>MCP Integrations</h1><p><a href="{{ route('mcp.execution') }}">Controlled tool execution</a></p><p>Discover tools on approved remote MCP servers using your own bearer credential. JSON Streamable HTTP protocol 2025-06-18 only; no AI calls, OAuth or SSE response handling.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">Check endpoint and credential.</p>@endif
<form method="post" action="{{ route('mcp.save') }}">@csrf
<label>Approved HTTPS endpoint<input type="url" name="endpoint" required maxlength="200"></label>
<label>Bearer token<input type="password" name="credential" required autocomplete="new-password"></label>
<button>Save connection</button></form></section>
@foreach($connections as $connection)
<section class="panel"><h2>{{ $connection->endpoint }}</h2><p>Last discovery: {{ $connection->discovered_at??'Never' }}</p>
@foreach($connection->tools['names']??[] as $name)<p><code>{{ $name }}</code></p>@endforeach
@if($connection->tools['partial']??false)<p>Partial list: further pages not imported.</p>@endif
<form method="post" action="{{ route('mcp.discover',$connection->id) }}">@csrf<button>Discover tools</button></form>
<form method="post" action="{{ route('mcp.remove',$connection->id) }}">@csrf @method('DELETE')<button>Disconnect</button></form></section>
@endforeach
<p>@if($connections->previousPageUrl())<a href="{{ $connections->previousPageUrl() }}">Previous</a>@endif @if($connections->nextPageUrl())<a href="{{ $connections->nextPageUrl() }}">Next</a>@endif</p>
@endsection
