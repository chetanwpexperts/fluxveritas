@extends('portal.layout')
@section('title','Workspace reports')
@section('content')
<section class="panel hero"><h1>Workspace reports</h1><p class="muted">Generate aggregate reports from actual workspace records. Export CSV for analysis in your spreadsheet application. No AI required.</p></section>
<form method="get" action="{{ route('reports.index') }}" class="panel marketplace-filters">
<label>Report<select name="type">@foreach($types as $key=>$label)<option value="{{ $key }}" @selected($key===$type)>{{ $label }}</option>@endforeach</select></label>
<label>Activity period (activity report only)<select name="days">@foreach([7,30,90] as $day)<option value="{{ $day }}" @selected($days===$day)>{{ $day }} days</option>@endforeach</select></label><button>Generate report</button>
</form>
<section class="panel"><h2>{{ $report['title'] }}</h2><p>{{ $report['scope'] }}</p><small>Generated UTC: {{ $report['at'] }}</small>
<table><thead><tr><th scope="col">Metric</th><th scope="col">Count</th></tr></thead><tbody>@foreach($report['rows'] as [$label,$count])<tr><td>{{ $label }}</td><td>{{ number_format($count) }}</td></tr>@endforeach</tbody></table>
<p><a class="btn" href="{{ route('reports.export',['type'=>$type,'days'=>$days]) }}">Download CSV</a></p><p class="muted">Export generates a fresh snapshot. Counts may change between preview and export. Reports do not contain credentials, raw event payloads or employee rankings.</p></section>
@endsection
