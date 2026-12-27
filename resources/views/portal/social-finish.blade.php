@extends('portal.layout')
@section('title','Create your workspace')
@section('content')
<section class="panel auth"><h1>Almost done</h1>
<p class="muted">Signed in with {{ $label }} as {{ $profile['email'] }}. Name your workspace to finish.</p>
@if($errors->any())<ul class="error" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
<form method="post" action="{{ route('social.finish.save') }}">@csrf
<label>Organization<input name="organization" required maxlength="150" value="{{ old('organization') }}" autocomplete="organization" autofocus></label>
<label>Full name<input name="name" required maxlength="150" value="{{ old('name', $profile['name']) }}" autocomplete="name"></label>
<button>Create workspace</button></form>
@unless($profile['email_verified'])<p class="muted">We will ask you to confirm your email address after this.</p>@endunless
<p><a href="{{ route('login') }}">Cancel</a></p></section>
@endsection
