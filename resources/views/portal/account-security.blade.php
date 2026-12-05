@extends('portal.layout')
@section('title','Account security')
@section('content')
<section class="panel"><h1>Account security</h1>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<p>Email: {{ auth()->user()->email }} — {{ $verified?'Verified':'Not verified' }}</p>
@if(!$verified)<form method="post" action="{{ route('verification.send') }}">@csrf<button>Send verification email</button></form>@endif
<p><a href="{{ route('dashboard') }}">Return to workspace</a></p></section>
<section class="panel"><h2>Sign out all devices</h2><p>Revokes database-backed sessions, including this device. Enter your current password to confirm.</p>
<form method="post" action="{{ route('account.revoke') }}">@csrf<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><button>Revoke sessions</button></form></section>
@endsection
