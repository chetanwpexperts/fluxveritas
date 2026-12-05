@extends('portal.layout')
@section('title','Integrations')
@section('content')
<p><a href="{{ route('dashboard') }}">Back to workspace</a></p>
<section class="panel"><h1>FluxConnect</h1><p><a href="{{ route('webhooks.index') }}">Manage inbound webhooks</a></p><p>Connect external business tools. AI is not required.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">Check repository and credential fields.</p>@endif
<h2>Read-only repository import</h2><p>GitHub: use owner/name and a repository-scoped Contents read token. GitLab.com: use numeric project ID and a scoped read_api token. Imports up to 30 recent commits without storing code, messages or author identities.</p>
<form method="post" action="{{ route('tools.save') }}">@csrf
<label>Provider<select name="driver"><option value="github">GitHub</option><option value="gitlab">GitLab.com</option></select></label><label>Repository or numeric project ID<input name="resource" required maxlength="200"></label>
<label>Access token<input type="password" name="credential" required autocomplete="new-password"></label>
<button>Save connection</button></form></section>
@foreach($connections as $connection)
<section class="panel"><h2>{{ $connection->driver }} — {{ $connection->resource }}</h2><p>Imported records: {{ $counts[$connection->id] ?? 0 }}</p><p>Last successful sync: {{ $connection->last_synced_at ?? 'Never' }}</p>
@if(isset($runs[$connection->id]))
<p>Latest run: {{ $runs[$connection->id]->status }} — {{ $runs[$connection->id]->created_at }}</p>
@if($runs[$connection->id]->status === 'failed')<p>Sync failed. Check credentials and retry using the button below.</p>@endif
@endif
<form method="post" action="{{ route('tools.sync',$connection->id) }}">@csrf<button>Queue sync / retry</button></form>
<p>Hourly sync: {{ $connection->auto_sync ? 'Enabled' : 'Disabled' }}</p>
<form method="post" action="{{ route('tools.schedule',$connection->id) }}">@csrf<input type="hidden" name="auto_sync" value="{{ $connection->auto_sync ? 0 : 1 }}"><button>{{ $connection->auto_sync ? 'Disable hourly sync' : 'Enable hourly sync' }}</button></form>
<form method="post" action="{{ route('tools.remove',$connection->id) }}">@csrf @method('DELETE')<button>Disconnect and delete imported records</button></form></section>
@endforeach
@endsection
