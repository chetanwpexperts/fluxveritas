<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>@yield('title') | OutraQHQ</title>
<link rel="stylesheet" href="{{ \App\Portal\AssetVersion::url('css/portal.css') }}"><link rel="stylesheet" href="{{ \App\Portal\AssetVersion::url('css/auth.css') }}"></head>
<body class="auth-page">
<a class="skip" href="#main-content">Skip to content</a>
<div class="auth-shell">
<aside class="auth-brand" aria-label="About OutraQHQ">
<a class="auth-logo" href="/"><span class="auth-mark" aria-hidden="true">O</span>OutraQHQ</a>
<div class="auth-pitch">
<p class="auth-pitch-title">Let AI work.<br>Stay in control.</p>
<p class="auth-pitch-text">Approve what matters, see every AI action in plain words, and pause everything with one switch.</p>
</div>
<div class="auth-demo" aria-hidden="true">
<div class="demo-card">
<div class="demo-row"><span class="demo-dot"></span><span class="demo-kicker">Waiting for approval</span><span class="demo-risk">High risk</span></div>
<p class="demo-title">Refund 5,000 to Acme Corp</p>
<p class="demo-meta">refund_payment on billing.yourcompany.com</p>
<div class="demo-actions"><span class="demo-approve"><svg viewBox="0 0 16 16" width="14" height="14"><path d="M3 8.5l3 3 7-7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>Approved by you</span><span class="demo-time">10:05</span></div>
</div>
<ol class="demo-log">
<li><span class="demo-link"></span><span>list_orders</span><em class="ok">allowed</em></li>
<li><span class="demo-link"></span><span>send_email</span><em class="ok">allowed</em></li>
<li><span class="demo-link"></span><span>delete_customer</span><em class="no">blocked</em></li>
</ol>
</div>
<nav class="auth-legal" aria-label="Legal"><a href="{{ route('legal.privacy') }}">Privacy</a><a href="{{ route('legal.terms') }}">Terms</a></nav>
</aside>
<main id="main-content" class="auth-main"><div class="auth-card">@yield('content')</div></main>
</div>
</body></html>
