@extends('portal.auth-layout')
@section('title', $register ? 'Create organization' : 'Sign in')
@section('content')
<h1>{{ $register ? 'Create your workspace' : 'Sign in' }}</h1>
<p class="auth-lead">{{ $register ? 'Free to start. No card, and no AI subscription needed.' : 'Welcome back. Your workspace works without an AI subscription.' }}</p>
@if(session('status'))<p class="auth-note" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<ul class="auth-error" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
@include('portal.auth-social')
<form method="post" action="{{ route($register ? 'register' : 'login') }}" class="auth-form">@csrf
@if($register)
<label>Organization<input name="organization" required maxlength="150" value="{{ old('organization') }}" autocomplete="organization" placeholder="Acme Traders"></label>
<label>Full name<input name="name" required maxlength="150" value="{{ old('name') }}" autocomplete="name"></label>
@endif
<label>Email<input type="email" name="email" required value="{{ old('email') }}" autocomplete="email" placeholder="you@company.com"></label>
<label>Password<input name="password" type="password" required autocomplete="{{ $register ? 'new-password' : 'current-password' }}" @if($register) minlength="12" placeholder="At least 12 characters" @endif></label>
@if($register)<label>Confirm password<input name="password_confirmation" type="password" required minlength="12" autocomplete="new-password"></label>@endif
@unless($register)<p class="auth-inline-link"><a href="{{ route('password.request') }}">Forgot password?</a></p>@endunless
@include('portal.form-challenge',['purpose'=>$register ? 'register' : 'login'])
<button class="auth-submit">{{ $register ? 'Create workspace' : 'Sign in' }}</button>
@if($register)<p class="auth-fine">By creating a workspace you agree to the <a href="{{ route('legal.terms') }}">Terms</a> and <a href="{{ route('legal.privacy') }}">Privacy Policy</a>.</p>@endif
</form>
<p class="auth-switch">@if($register)Already have a workspace? <a href="{{ route('login') }}">Sign in</a>@else New to OutraQHQ? <a href="{{ route('register') }}">Create a workspace</a><br>Invited by your team? <a href="{{ route('members.accept.form') }}">Join with your code</a>@endif</p>
@endsection
