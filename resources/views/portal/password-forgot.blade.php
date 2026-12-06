@extends('portal.layout')
@section('title','Forgot password')
@section('content')
<section class="panel auth"><h1>Recover your account</h1>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<form method="post" action="{{ route('password.email') }}">@csrf<label>Email<input type="email" name="email" required autocomplete="email"></label>@include('portal.form-challenge',['purpose'=>'forgot'])
<button>Send reset link</button></form><p><a href="{{ route('login') }}">Back to sign in</a></p></section>
@endsection
