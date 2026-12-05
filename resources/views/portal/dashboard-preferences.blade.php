@extends('portal.layout')
@section('title','Customize dashboard')
@section('content')
<section class="panel hero"><h1>Customize your dashboard</h1><p class="muted">Choose the sections relevant to your work and an activity period. Preferences apply to this signed-in session only and never grant additional access.</p></section>
<form class="panel" method="post" action="{{ route('dashboard.preferences.save') }}">@csrf
@if($errors->any())<p role="alert">Check your dashboard preferences.</p>@endif
<h2>Visible sections</h2>
@foreach($available as $key=>$label)<label><input type="checkbox" name="sections[]" value="{{ $key }}" @checked(in_array($key,$selected['sections'],true))> {{ $label }}</label>@endforeach
<label>Activity chart period<select name="days">@foreach([7,30,90] as $day)<option value="{{ $day }}" @selected($selected['days']===$day)>{{ $day }} days</option>@endforeach</select></label>
<button>Save dashboard</button></form>
<form class="panel" method="post" action="{{ route('dashboard.preferences.reset') }}">@csrf<button class="secondary">Restore default dashboard</button> <a href="{{ route('dashboard') }}">Cancel</a></form>
@endsection
