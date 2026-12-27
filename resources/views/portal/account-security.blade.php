@extends('portal.layout')
@section('title','Account security')
@section('content')
<section class="panel"><h1>Account security</h1>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<p>Email: {{ auth()->user()->email }} — {{ $verified?'Verified':'Not verified' }}</p>
@if(!$verified)<form method="post" action="{{ route('verification.send') }}">@csrf<button>Send verification email</button></form>@endif
<p><a href="{{ route('dashboard') }}">Return to workspace</a></p></section>
@php
$user=auth()->user();
$twoFactorOn=\App\Portal\TwoFactor::enabled($user);
$setup=$twoFactorOn?null:\App\Http\Controllers\TwoFactorController::setupDetails($user);
$workspaceRequires=\App\Http\Controllers\TwoFactorController::workspaceRequires($user);
@endphp
<section class="panel"><h2>Two-factor login</h2>
@if(!$verified)
<p>Verify your email address first, then you can turn on two-factor login.</p>
@elseif($twoFactorOn)
<p><strong>On.</strong> Signing in needs your password and a code from your authenticator app. Recovery codes left: {{ \App\Portal\TwoFactor::recoveryLeft($user) }}.</p>
<form method="post" action="{{ route('two-factor.recovery') }}">@csrf<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><button>Make new recovery codes</button></form>
@unless($workspaceRequires||$user->is_platform_admin)
<form method="post" action="{{ route('two-factor.disable') }}">@csrf<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><label>Code from your app<input name="code" required autocomplete="one-time-code" maxlength="32"></label><button>Turn off two-factor login</button></form>
@endunless
@elseif($setup)
<p>1. Open an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password or similar) and add an account with this key:</p>
<p><code class="totp-key">{{ $setup['secret'] }}</code></p>
<p class="muted">On your phone you can also <a href="{{ $setup['uri'] }}">open it in your authenticator app</a>. Account: {{ $user->email }}, type: time based.</p>
<p>2. Enter the 6-digit code the app shows:</p>
<form method="post" action="{{ route('two-factor.confirm') }}">@csrf<label>Code<input name="code" required autocomplete="one-time-code" inputmode="numeric" maxlength="16"></label><button>Turn on two-factor login</button></form>
<form method="post" action="{{ route('two-factor.cancel') }}">@csrf<button class="secondary">Cancel setup</button></form>
@else
<p>Add a second step to sign-in: a 6-digit code from an authenticator app on your phone. Someone with your password still cannot get in.</p>
<form method="post" action="{{ route('two-factor.start') }}">@csrf<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><button>Set up two-factor login</button></form>
@endif
</section>
@if($user->role==='owner'&&$verified)
<section class="panel"><h2>Require two-factor for this workspace</h2>
<p>{{ $workspaceRequires?'Everyone in this workspace must use two-factor login.':'Two-factor login is optional for members.' }}</p>
<form method="post" action="{{ route('two-factor.workspace') }}">@csrf<input type="hidden" name="required" value="{{ $workspaceRequires?0:1 }}">
<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>
<button>{{ $workspaceRequires?'Make it optional':'Require it for everyone' }}</button></form></section>
@endif
@php($socialProviders=\App\Portal\SocialLogin::available())
@php($connected=\Illuminate\Support\Facades\DB::table('social_accounts')->where('user_id',$user->id)->pluck('provider')->all())
@if($socialProviders||$connected)
<section class="panel"><h2>Sign in with Google or Facebook</h2>
@foreach(['google'=>'Google','facebook'=>'Facebook'] as $p=>$name)
@if(in_array($p,$connected,true))
<form method="post" action="{{ route('social.disconnect',$p) }}">@csrf<p>{{ $name }}: <strong>connected</strong> <button class="secondary">Disconnect</button></p></form>
@elseif(in_array($p,$socialProviders,true))
<p>{{ $name }}: not connected · <a href="{{ route('social.redirect',$p) }}">Connect {{ $name }}</a></p>
@endif
@endforeach
</section>
@endif
<section class="panel"><h2>Sign out all devices</h2><p>Revokes database-backed sessions, including this device. Enter your current password to confirm.</p>
<form method="post" action="{{ route('account.revoke') }}">@csrf<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><button>Revoke sessions</button></form></section>
@endsection
