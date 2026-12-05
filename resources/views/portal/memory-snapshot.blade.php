<p class="muted">Captured {{ $snapshot['generated_at'] }} · Stored historical observation</p>
@if($snapshot['finding']!==null)
@php($finding=$snapshot['finding'])
<h3>{{ $finding['title'] }}</h3><p>Observed count: {{ number_format($finding['count']) }}</p><p>{{ $finding['method'] }}</p>
@foreach($finding['records'] as $record)<p>{{ $record['label'] }} · {{ $record['reference'] }}<br><small>{{ $record['detail'] }}</small></p>@endforeach
<p>{{ $finding['recommendation'] }}</p>
@else
<p>The original check did not produce a finding at this review. Missing data or changed records may explain this; it is not proof of resolution.</p>
@endif
