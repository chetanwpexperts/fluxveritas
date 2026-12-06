@extends('portal.layout')
@section('title','Automation templates')
@section('content')
<p><a href="{{ route('workflows.index') }}">Back to automation</a></p>
<section class="panel hero"><p class="eyebrow">Business Automation / Templates</p><h1>Start with a ready-made automation</h1><p class="muted">Choose a template, review its trigger and activate it. Each template creates a real business rule and an internal review workflow. No AI or external writes.</p></section>
<div class="grid marketplace-grid">
@foreach($templates as $key=>$template)
<article class="panel module-card"><span class="module-mark" aria-hidden="true">⇄</span><h2>{{ $template['name'] }}</h2><p>{{ $template['description'] }}</p><small>Default: {{ $template['threshold'] }} events or failures · {{ $template['window_hours'] }} hours</small><p class="muted">Owner approval required</p><a class="btn" href="{{ route('workflows.templates.show',$key) }}">Configure template</a></article>
@endforeach
</div>
@endsection
