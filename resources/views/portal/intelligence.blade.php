@extends('portal.layout')
@section('title','Intelligence')
@section('content')
<p><a href="{{ route('dashboard') }}">Back to workspace</a></p>
<section class="panel"><h1>Flux Intelligence</h1><p>Observed events across connected sources. No AI required.</p>
<form method="get" action="{{ route('intelligence.index') }}">
<label>UTC reporting period<select name="days">@foreach([7,30,90] as $period)<option value="{{ $period }}" @selected($days===$period)>{{ $period }} days</option>@endforeach</select></label>
<label>Timeline source<select name="source"><option value="">All sources</option>@foreach(['github','gitlab','rest','webhook'] as $type)<option value="{{ $type }}" @selected($source===$type)>{{ $type }}</option>@endforeach</select></label>
<button>Apply filters</button></form></section>
<div class="grid"><section class="panel"><h2>Observed events</h2><p style="font-size:2rem">{{ number_format($summary['total']) }}</p><p class="muted">All sources, selected period.</p></section>
<section class="panel"><h2>By source type</h2>@forelse($summary['sources'] as $row)<p>{{ $row->source_type }}: {{ $row->total }}</p>@empty<p>No observed events.</p>@endforelse</section>
<section class="panel"><h2>Top event types</h2>@forelse($summary['kinds'] as $row)<p>{{ $row->kind }}: {{ $row->total }}</p>@empty<p>No observed events.</p>@endforelse</section></div>
<section class="panel"><h2>Activity timeline</h2><p class="muted">Counts reflect imported records, not total work or employee performance. Sources may overlap or have incomplete history.</p>
<div style="overflow:auto"><table style="width:100%;text-align:left;border-collapse:collapse"><thead><tr><th>UTC time</th><th>Source</th><th>Event</th></tr></thead><tbody>
@forelse($timeline as $event)<tr><td>{{ $event->occurred_at }}</td><td>{{ $event->source_type }} — {{ $event->source_name }}</td><td>{{ $event->kind }}</td></tr>@empty<tr><td colspan="3">No events in this period and filter.</td></tr>@endforelse
</tbody></table></div>
<p>@if($timeline->previousPageUrl())<a href="{{ $timeline->previousPageUrl() }}">Previous</a>@endif @if($timeline->nextPageUrl())<a href="{{ $timeline->nextPageUrl() }}">Next</a>@endif</p></section>
@endsection
