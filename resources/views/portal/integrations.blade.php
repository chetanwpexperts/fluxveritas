@extends('portal.layout')
@section('title','Integrations')
@section('content')
<p><a href="{{ route('dashboard') }}">Back to workspace</a></p>
<section class="panel"><h1>FluxConnect</h1><p>Connect external business tools. AI is not required.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">Check repository and credential fields.</p>@endif
<h2>GitHub — read-only import</h2><p>Use a repository-scoped token with read-only Contents access. Imports the latest 30 commits on the default branch, without code, messages or author identities.</p>
<form method="post" action="{{ route('tools.save') }}">@csrf
<label>Repository (owner/name)<input name="resource" required maxlength="200"></label>
<label>Access token<input type="password" name="credential" required autocomplete="new-password"></label>
<button>Save connection</button></form></section>
@foreach($connections as $connection)
<section class="panel"><h2>{{ $connection->resource }}</h2><p>Imported records: {{ $counts[$connection->id] ?? 0 }}</p><p>Last successful sync: {{ $connection->last_synced_at ?? 'Never' }}</p>
@if(isset($runs[$connection->id]))
<p>Latest run: {{ $runs[$connection->id]->status }} — {{ $runs[$connection->id]->created_at }}</p>
@if($runs[$connection->id]->status === 'failed')<p>Sync failed. Check credentials and retry using the button below.</p>@endif
@endif
<form method="post" action="{{ route('tools.sync',$connection->id) }}">@csrf<button>Queue sync / retry</button></form>
<form method="post" action="{{ route('tools.remove',$connection->id) }}">@csrf @method('DELETE')<button>Disconnect and delete imported records</button></form></section>
@endforeach
@endsection
