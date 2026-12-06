@extends('portal.layout')
@section('title','Connection details')
@section('content')
<p><a href="{{ route('tools.index') }}">All connections</a> · <a href="{{ route('marketplace.index') }}">Marketplace</a></p>
<section class="panel hero"><p class="eyebrow">Integrations / Verify</p><h1>{{ $connection->driver }} — {{ $connection->resource }}</h1><p class="muted">{{ $connection->last_synced_at?'Last successful sync: '.$connection->last_synced_at:'Not verified since setup or credential change' }}</p></section>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
<section class="panel"><h2>Verify connection</h2><p>This queues a real read-only import, subject to workspace limits. A background worker must be running. No credential or provider response body is shown.</p>
<form method="post" action="{{ route('tools.sync',$connection->id) }}">@csrf<button>Queue verification sync</button></form>
<p><a href="{{ route('tools.detail',$connection->id) }}">Refresh status</a></p>
<p>Hourly synchronization: {{ $connection->auto_sync?'Enabled':'Disabled' }}</p>
</section>
<section class="panel"><h2>Run history</h2><p class="muted">Historical runs may predate the most recent credential change. They are not proof of current access.</p>
@forelse($runs as $run)
<div class="panel"><h3>{{ ucfirst($run->status) }} · #{{ $run->id }}</h3><p>{{ $run->created_at }} @if($run->event_count!==null) · {{ $run->event_count }} events processed @endif</p>
@if($run->status==='failed')<p>{{ match($run->error_code){'event_quota'=>'Workspace event quota reached. Review imported data and limits.','dispatch_failed'=>'Queue dispatch failed. Ask the operator to check the queue.','stale_queue'=>'Job expired while queued. Check the worker.','stale_worker','worker_failed'=>'Worker stopped or timed out. Check the worker before retrying.',default=>'Import failed. Check read permissions, resource identifier and provider availability.'} }}</p>@endif
</div>
@empty<p>No synchronization runs yet.</p>@endforelse
<p>@if($runs->previousPageUrl())<a href="{{ $runs->previousPageUrl() }}">Previous</a>@endif @if($runs->nextPageUrl())<a href="{{ $runs->nextPageUrl() }}">Next</a>@endif</p>
</section>
@endsection
