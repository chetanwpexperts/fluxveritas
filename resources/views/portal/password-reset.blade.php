@extends('portal.auth-layout')
@section('title','Reset password')
@section('content')
<h1>Reset password</h1>
@if($errors->any())<p class="auth-error" role="alert">{{ $errors->first() }}</p>@endif
<form method="post" action="{{ route('password.update') }}">@csrf<input type="hidden" name="token" value="{{ $token }}">
<label>Email<input type="email" name="email" required value="{{ $email }}" autocomplete="email"></label>
<label>New password<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
<label>Confirm password<input type="password" name="password_confirmation" required autocomplete="new-password"></label>@include('portal.form-challenge',['purpose'=>'reset'])
<button class="auth-submit">Reset password</button></form>
@endsection
