@extends('portal.layout')
@section('title','Plans and usage')
@section('content')
<section class="panel hero"><p class="eyebrow">Workspace / Subscription</p><h1>Plans and usage</h1><p class="muted">Current access: {{ $plans[$plan]['label'] }}. Paid checkout is not available. Pilot access is assigned by the deployment operator; no payment is collected.</p></section>
<section class="panel"><h2>Current resource usage</h2>
@foreach($usage as $key=>[$label,$used])
<div class="panel"><strong>{{ $label }}</strong><p>{{ number_format($used) }} / {{ number_format($limits[$key]) }}</p>
<progress max="{{ max(1,$limits[$key]) }}" value="{{ min($used,max(1,$limits[$key])) }}" aria-label="{{ $label }}"></progress>
@if($used>=$limits[$key])<p class="muted">Limit reached or exceeded. Existing records are not automatically deleted.</p>@endif
</div>
@endforeach
<p class="muted">Limits also respect deployment safety caps and the existing member cap. Daily sync usage counts retained runs, not billable units. AI provider charges remain separate.</p></section>
<h2>Plan comparison</h2>
<div class="grid">
@foreach($plans as $key=>$item)
<section class="panel"><h3>{{ $item['label'] }}</h3><p>{{ $key===$plan?'Current plan':'Operator-assigned access' }}</p>
@foreach($item['limits'] as $resource=>$cap)<p>{{ $usage[$resource][0] }}: {{ number_format($cap) }}</p>@endforeach
<p class="muted">{{ $key==='free'?'No subscription charge':'Pilot only — pricing and checkout not configured' }}</p></section>
@endforeach
</div>
<section class="panel"><h2>Plan change history</h2>
@forelse($changes as $change)<p>{{ $change->previous_plan }} → {{ $change->new_plan }} · {{ $change->created_at }}</p>@empty<p>No plan changes recorded.</p>@endforelse
</section>
@endsection
