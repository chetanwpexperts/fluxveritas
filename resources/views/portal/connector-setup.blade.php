@extends('portal.layout')
@section('title','Connector setup')
@section('content')
<p><a href="{{ route('marketplace.index') }}">Back to marketplace</a></p>
@php($name=['github'=>'GitHub','gitlab'=>'GitLab.com','rest'=>'REST API'][$driver])
<section class="panel hero"><p class="eyebrow">Integrations / Setup</p><h1>Connect {{ $name }}</h1><p class="muted">1. Prepare read-only access · 2. Save securely · 3. Verify with a synchronization</p></section>
<section class="panel"><h2>1. Prepare access</h2>
@if($driver==='github')
<p>Create a fine-grained personal access token in your GitHub account. Restrict it to the selected repository with Contents read access. Use the repository owner/name, not a full URL.</p>
@elseif($driver==='gitlab')
<p>Create a project-scoped token with read_api access on GitLab.com. Find the numeric project ID in the project settings.</p>
@else
<p><a href="{{ route('mapping.index') }}">Preview JSON mapping with synthetic data</a></p>
<p>Ask the deployment operator to approve the exact HTTPS hostname. Prepare a read-only bearer token or API key and identify the JSON paths for event ID, kind and timestamp.</p>
@endif
<p>Only normalized event metadata is imported. Do not supply administrator tokens or personal data in event identifiers.</p></section>
<section class="panel"><h2>2. Save connection</h2>
@if($errors->any())<p role="alert">Check the fields and connector requirements. Credentials are never redisplayed.</p>@endif
@if($restricted)<p role="alert">REST setup is disabled until an operator approves a hostname.</p>
@else
<form method="post" action="{{ route($driver==='rest'?'tools.rest.save':'tools.save') }}">@csrf
<input type="hidden" name="guided" value="1">
@if($driver==='rest')
<label>Approved HTTPS endpoint<input type="url" name="resource" required maxlength="200"></label>
<label>Authentication<select name="header_name"><option value="Authorization">Bearer token</option><option value="X-API-Key">X-API-Key</option></select></label>
<label>Items path (blank for root array)<input name="items_path" maxlength="160" placeholder="data.items"></label>
<label>Event ID path<input name="external_id" required maxlength="160" value="{{ old('external_id','id') }}"></label>
<label>Event type path<input name="kind" required maxlength="160" value="{{ old('kind','type') }}"></label>
<label>Timestamp path<input name="occurred_at" required maxlength="160" value="{{ old('occurred_at','timestamp') }}"></label>
@else
<input type="hidden" name="driver" value="{{ $driver }}">
<label>{{ $driver==='github'?'Repository owner/name':'Numeric project ID' }}<input name="resource" required maxlength="200" placeholder="{{ $driver==='github'?'example/project':'123456' }}"></label>
@endif
<label>Read-only credential<input type="password" name="credential" required maxlength="4096" autocomplete="new-password"></label>
<p class="muted">Saving an existing connection replaces its credential and resets verification. No request is sent until you explicitly queue a sync.</p>
<button>Save and continue</button></form>
@endif
</section>
<section class="panel"><h2>3. Verify</h2><p>After saving, queue the first synchronization and review the result. A successful run confirms the import completed; a saved credential alone does not prove access.</p></section>
@endsection
