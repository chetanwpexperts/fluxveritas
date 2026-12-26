@extends('portal.layout')
@section('title','Activity')
@section('content')
<section class="panel"><h1>What happened</h1>
<p>Everything AI and automation did in this workspace, in plain words: what ran, what is waiting for you, what was blocked and what went wrong.</p>
<nav class="period-tabs" aria-label="Period">@foreach(\App\Portal\ActivityFeed::PERIODS as $period)<a href="{{ route('activity.index',['days'=>$period]) }}" @if($days===$period) aria-current="page" @endif>{{ $period===1?'Last 24 hours':'Last '.$period.' days' }}</a> @endforeach</nav>
<div class="grid activity-counts">
<div class="panel"><p class="metric-number">{{ $counts['ran'] }}</p><p>Ran</p></div>
<div class="panel"><p class="metric-number">{{ $counts['waiting'] }}</p><p>Waiting for you</p></div>
<div class="panel"><p class="metric-number">{{ $counts['blocked'] }}</p><p>Blocked or rejected</p></div>
<div class="panel"><p class="metric-number">{{ $counts['problems'] }}</p><p>Alerts and problems</p></div>
</div></section>
<section class="panel"><h2>Timeline</h2>
@forelse($items as $item)
<p class="activity-item tone-{{ $item['tone'] }}"><small>{{ $item['at']->format('d M H:i') }} UTC</small> {{ $item['text'] }}@if($item['route']) · <a href="{{ route($item['route']) }}">Open</a>@endif</p>
@empty
<p class="muted">Nothing happened in this period. Connect a tool or set up an automation to see activity here.</p>
@endforelse
@if(count($items)>=150)<p class="muted">Showing the latest 150 entries.</p>@endif
</section>
@endsection
