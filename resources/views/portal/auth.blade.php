@extends('portal.layout')
@section('title', $register ? 'Create organization' : 'Sign in')
@section('content')
<section class="panel auth"><h1>{{ $register ? 'Create your organization' : 'Sign in' }}</h1>
<p class="muted">Your workspace works without an AI subscription.</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<ul class="error" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
@php($socialProviders=\App\Portal\SocialLogin::available())
@if($socialProviders)
<div class="social-login">@foreach($socialProviders as $p)<a class="btn" href="{{ route('social.redirect',$p) }}">Continue with {{ ['google'=>'Google','facebook'=>'Facebook'][$p] }}</a>@endforeach</div>
<p class="muted social-or">or with email</p>
@endif
<form method="post" action="{{ route($register ? 'register' : 'login') }}">@csrf
@if($register)
<label>Organization<input name="organization" required maxlength="150" value="{{ old('organization') }}" autocomplete="organization"></label>
<label>Full name<input name="name" required maxlength="150" value="{{ old('name') }}" autocomplete="name"></label>
@endif
<label>Email<input type="email" name="email" required value="{{ old('email') }}" autocomplete="email"></label>
<label>Password<input name="password" type="password" required autocomplete="{{ $register ? 'new-password' : 'current-password' }}" @if($register) minlength="12" @endif></label>
@if($register)<label>Confirm password<input name="password_confirmation" type="password" required minlength="12" autocomplete="new-password"></label>@endif
@include('portal.form-challenge',['purpose'=>$register ? 'register' : 'login'])
@if($register)<p class="muted">By creating a workspace you agree to the <a href="{{ route('legal.terms') }}">Terms</a> and <a href="{{ route('legal.privacy') }}">Privacy Policy</a>.</p>@endif
<button>{{ $register ? 'Create workspace' : 'Sign in' }}</button></form>
<p><a href="{{ route($register ? 'login' : 'register') }}">{{ $register ? 'Already registered? Sign in' : 'Create an organization' }}</a></p>@if(!$register)<p><a href="{{ route('password.request') }}">Forgot password?</a> · <a href="{{ route('members.accept.form') }}">Join with invitation</a></p>@endif</section>
@endsection
