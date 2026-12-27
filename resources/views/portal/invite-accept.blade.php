@extends('portal.auth-layout')
@section('title','Accept invitation')
@section('content')
<h1>Join an organization</h1><p>Enter the private invitation code received from your administrator.</p>@if($errors->any())<p class="auth-error" role="alert">{{ $errors->first() }}</p>@endif
<form method="post" action="{{ route('members.accept') }}">@csrf
<label>Invitation code<input name="token" type="password" autocomplete="off" required></label><label>Name<input name="name" required maxlength="150"></label><label>Password<input name="password" type="password" autocomplete="new-password" required minlength="12"></label><label>Confirm password<input name="password_confirmation" type="password" autocomplete="new-password" required></label>@include('portal.form-challenge',['purpose'=>'join'])
<button class="auth-submit">Join organization</button></form>
@endsection
