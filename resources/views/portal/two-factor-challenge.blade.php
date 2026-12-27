@extends('portal.layout')
@section('title','Two-factor login')
@section('content')
<section class="panel auth"><h1>Enter your login code</h1>
<p class="muted">Open your authenticator app and enter the 6-digit code for OutraqHQ. Lost your phone? Enter one of your recovery codes instead.</p>
@if($errors->any())<ul class="error" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
<form method="post" action="{{ route('two-factor.answer') }}">@csrf
<label>Code<input name="code" required autofocus autocomplete="one-time-code" inputmode="text" maxlength="32"></label>
<button>Sign in</button></form>
<p><a href="{{ route('login') }}">Start again</a></p></section>
@endsection
