@extends('portal.auth-layout')
@section('title','Forgot password')
@section('content')
<h1>Recover your account</h1>
@if(session('status'))<p class="auth-note" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p class="auth-error" role="alert">{{ $errors->first() }}</p>@endif
<form method="post" action="{{ route('password.email') }}">@csrf<label>Email<input type="email" name="email" required autocomplete="email"></label>@include('portal.form-challenge',['purpose'=>'forgot'])
<button class="auth-submit">Send reset link</button></form><p><a href="{{ route('login') }}">Back to sign in</a></p>
@endsection
