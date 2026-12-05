<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>@yield('title') | FluxVeritas</title>
<link rel="stylesheet" href="{{ asset('css/portal.css') }}"><script src="{{ asset('js/portal-theme.js') }}"></script></head><body>
<a class="skip" href="#main-content">Skip to content</a>
@auth
<div class="shell"><aside class="sidebar"><a class="brand" href="{{ route('dashboard') }}"><span class="brand-mark" aria-hidden="true">F</span>FluxVeritas</a>
<div class="desktop-nav">@include('portal.nav')</div><details class="mobile-nav"><summary>Workspace navigation</summary>@include('portal.nav')</details>
<p class="nav-caption">Your data. Your integrations.<br>AI is always optional.</p></aside>
<div class="workspace"><header class="topbar"><span class="topbar-title">@yield('title')</span><div class="topbar-actions"><span class="role">{{ auth()->user()->role }}</span><button type="button" class="secondary theme-switch" data-theme-toggle aria-pressed="false">Dark mode</button><form method="post" action="{{ route('logout') }}">@csrf<button class="secondary">Sign out</button></form></div></header>
<main id="main-content">@yield('content')</main></div></div>
@else
<div class="guest-shell"><header class="guest-header"><a class="brand" href="/"><span class="brand-mark" aria-hidden="true">F</span>FluxVeritas</a><div class="topbar-actions"><button type="button" class="secondary theme-switch" data-theme-toggle aria-pressed="false">Dark mode</button><a href="{{ route('login') }}">Sign in</a></div></header><main id="main-content">@yield('content')</main></div>
@endauth
</body></html>
