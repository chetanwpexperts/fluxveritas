@extends('portal.layout')
@section('title','Recovery codes')
@section('content')
<section class="panel"><h1>{{ $fresh ? 'Two-factor login is on' : 'New recovery codes' }}</h1>
<p>Save these recovery codes somewhere safe, such as a password manager. Each code works once if you lose your phone. This is the only time they are shown.@unless($fresh) Your old codes no longer work.@endunless</p>
<ul class="recovery-codes">@foreach($codes as $code)<li><code>{{ $code }}</code></li>@endforeach</ul>
<p><a class="button" href="{{ route('account.security') }}">I have saved them</a></p></section>
@endsection
