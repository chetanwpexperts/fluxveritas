@extends('portal.layout')
@section('title','Invitation code')
@section('content')
<section class="panel"><h1>Copy invitation code</h1><p>Shown once. Share privately with the invited recipient, along with the acceptance page URL.</p><label>Acceptance page<input readonly value="{{ route('members.accept.form') }}"></label><label>Code<input readonly value="{{ $token }}" autocomplete="off"></label><a href="{{ route('members.index') }}">Return to members</a></section>
@endsection
