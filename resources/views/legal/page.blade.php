<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title') · OutraQHQ</title>
<meta name="robots" content="{{ app()->environment('production') ? 'index, follow' : 'noindex, nofollow' }}">
<link rel="stylesheet" href="{{ \App\Portal\AssetVersion::url('css/landing.css') }}">
</head><body>
<a class="skip" href="#main">Skip to content</a>
<header class="wrap nav"><a class="brand" href="/"><span class="mark" aria-hidden="true">O</span>OutraQHQ</a><nav aria-label="Legal"><a href="{{ route('legal.privacy') }}">Privacy</a><a href="{{ route('legal.terms') }}">Terms</a><a href="{{ route('legal.deletion') }}">Data deletion</a></nav></header>
<main id="main" class="wrap legal">@yield('content')</main>
<footer class="wrap footer"><span>OutraQHQ · operated by Chetan Sharma (ChetanBuilds), VPO Morni Hills, Panchkula, Haryana 134205, India · <a href="mailto:info@chetanbuilds.com">info@chetanbuilds.com</a></span></footer>
</body></html>
