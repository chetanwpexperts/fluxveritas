@extends('portal.layout')
@section('title','Plans and usage')
@section('content')
<section class="panel hero"><p class="eyebrow">Workspace / Plan</p><h1>Plans and usage</h1>
<p>Your plan: <strong>{{ $plans[$plan]['label'] }}</strong>. Plans differ only in how much you can connect and store. Every plan includes every feature.</p>
@if($offerStatus==='pending')<p role="status"><strong>Launch offer:</strong> your request is being checked. We usually confirm within a day, and you will get an email.</p>@endif
@if($offerEnds)<p role="status"><strong>Launch offer:</strong> your workspace has the {{ $plans[$plan]['label'] }} plan free until {{ $offerEnds->format('j M Y') }}. After that it moves to Free. Nothing is deleted; new items wait if you are over a Free limit.</p>@endif
<p class="muted">Online payment is not available yet. To move to a larger plan, contact us and we will switch your workspace.</p></section>
<section class="panel"><h2>Included in every plan</h2>
<ul class="included">
<li>Pause all AI and automation with one switch</li>
<li>Smart approvals with risk levels and plain-language cards</li>
<li>Approval emails to owners</li>
<li>Activity feed, alerts, goals and reports</li>
<li>Owner, admin, manager, member, viewer and employee roles</li>
<li>Tamper-evident log of every AI action</li>
<li>Signed webhooks, Shopify and Razorpay quick connect</li>
<li>Encrypted credentials and rate limiting</li>
</ul></section>
<section class="panel"><h2>Your usage</h2>
@foreach($usage as $key=>[$label,$used])
<div class="panel"><strong>{{ $label }}</strong><p>{{ number_format($used) }} of {{ number_format($limits[$key]) }}</p>
<progress max="{{ max(1,$limits[$key]) }}" value="{{ min($used,max(1,$limits[$key])) }}" aria-label="{{ $label }}"></progress>
@if($used>=$limits[$key])<p class="muted">You have reached this limit. Nothing is deleted; new items wait until you free space or move to a larger plan.</p>@endif
</div>
@endforeach
<p class="muted">Charges from your own AI provider account, if you connect one, are billed by that provider.</p></section>
<h2>Compare plans</h2>
<div class="grid">
@foreach($plans as $key=>$item)
<section class="panel"><h3>{{ $item['label'] }}</h3><p>{{ $key===$plan?'Your current plan':'Available on request' }}</p>
@foreach($item['limits'] as $resource=>$cap)<p>{{ $usage[$resource][0] }}: {{ number_format($cap) }}</p>@endforeach
<p class="muted">{{ $key==='free'?'Free':'Price on request during early access' }}</p></section>
@endforeach
</div>
<section class="panel"><h2>Plan change history</h2>
@forelse($changes as $change)<p>{{ $change->previous_plan }} → {{ $change->new_plan }} · {{ $change->created_at }}</p>@empty<p>No plan changes yet.</p>@endforelse
</section>
@endsection
