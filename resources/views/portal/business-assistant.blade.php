@extends('portal.layout')
@section('title','Business assistant')
@section('content')
<section class="panel hero"><p class="eyebrow">FluxVeritas / Ask your workspace</p><h1>Business assistant</h1><p class="muted">Ask supported questions about your actual business records. Answers use deterministic read-only queries, not an AI model. No API key required.</p></section>
<section class="panel"><h2>Ask a question</h2>
@if($error)<p role="alert">{{ $error }}</p>@endif
<form method="post" action="{{ route('assistant.ask') }}">@csrf
<label>Business question<input name="question" required maxlength="240" autocomplete="off" placeholder="What needs attention?"></label><button>Get answer</button></form>
<p class="muted">Do not enter confidential information. Questions are not saved or sent to AI providers.</p></section>
@if($answer)
<section class="panel"><p class="eyebrow muted">Workspace answer</p><h2>{{ $answer['title'] }}</h2><p>{{ $answer['message'] }}</p><small>Snapshot: {{ $answer['at'] }}</small>
@foreach($answer['rows'] as $row)<p>@if(isset($row['url']))<a href="{{ $row['url'] }}">{{ $row['label'] }}</a>@else<strong>{{ $row['label'] }}</strong>@endif<br><small>{{ $row['detail'] }}</small></p>@endforeach
@foreach($answer['links'] as $link)<a class="btn secondary" href="{{ $link['url'] }}">{{ $link['label'] }}</a> @endforeach
<p class="muted">Results are limited to the first 10 relevant records (8 for operational attention lists). Counts cover the entire matching scope.</p></section>
@endif
<section class="panel"><h2>Suggested questions</h2><div class="grid">
@foreach($examples as $example)<form method="post" action="{{ route('assistant.ask') }}">@csrf<button class="secondary" name="question" value="{{ $example }}">{{ $example }}</button></form>@endforeach
</div></section>
@if(auth()->user()->role==='owner')
<section class="panel"><h2>Optional AI summaries</h2><p>For a provider-generated aggregate activity summary, use FluxAI with your own API account and explicit consent. Your question is not forwarded to the provider.</p><a class="btn secondary" href="{{ route('ai.execution') }}">Open FluxAI</a></section>
@endif
@endsection
