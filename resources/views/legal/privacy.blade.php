@extends('legal.page')
@section('title','Privacy Policy')
@section('content')
<h1>Privacy Policy</h1>
<p class="note">Last updated: 27 December 2026</p>
<p>OutraQHQ (outraqhq.com) is operated by Chetan Sharma, trading as ChetanBuilds, VPO Morni Hills, Panchkula, Haryana 134205, India ("we", "us"). This policy explains what we collect when you use OutraQHQ, why, and the choices you have. We do not sell your data and we do not show advertising.</p>

<h2>What we collect</h2>
<ul>
<li><strong>Account details:</strong> your name, email address and a securely hashed password. If you turn on two-factor login we store an encrypted authenticator key and hashed recovery codes.</li>
<li><strong>Sign in with Google or Facebook:</strong> if you choose this, we receive your account ID with that provider, your name and your email address. We do not receive or store your Google or Facebook password, and we do not keep their access tokens.</li>
<li><strong>Workspace content you add:</strong> projects, tasks, comments, rules, automations, goals, decisions and similar records you or your team create.</li>
<li><strong>Connections you set up:</strong> access tokens, API keys and webhook secrets for tools you connect. These are stored encrypted.</li>
<li><strong>Events from connected tools:</strong> for webhooks (for example Shopify, Razorpay, WhatsApp Business or Google Sheets) we keep only an event ID, its type and its time. We do not store order details, message text, phone numbers or sheet contents.</li>
<li><strong>AI tool requests:</strong> details and results of MCP tool requests you approve are stored encrypted, together with a tamper-evident record of each action.</li>
<li><strong>Security and usage data:</strong> IP address, browser session cookies, sign-in times and records of security-relevant actions, used to keep accounts safe, limit abuse and investigate problems.</li>
</ul>

<h2>Why we use it</h2>
<ul>
<li>To provide the service: sign you in, run your workspace, connections, alerts and automations.</li>
<li>To keep it secure: verify email addresses, block temporary email services, detect abuse and keep audit records.</li>
<li>To contact you about your account: verification emails, approval notifications, launch offer status and important service notices.</li>
</ul>
<p>Under India's Digital Personal Data Protection Act, 2023 we process your personal data on the basis of your consent when you create an account, and for the legitimate uses the Act allows. Where the GDPR applies, our legal bases are performing our contract with you, our legitimate interest in keeping the service secure, and your consent where we ask for it.</p>

<h2>Who we share it with</h2>
<ul>
<li><strong>Service providers</strong> that run the service for us: our server hosting provider and our email delivery provider. They process data only on our instructions.</li>
<li><strong>AI providers you choose:</strong> OutraQHQ works without AI. If you add your own OpenAI or Anthropic key and use AI summaries, the summary text you request is sent to that provider under your account with them.</li>
<li><strong>Tools you connect:</strong> when you connect a tool or MCP server, we exchange data with it as you configure.</li>
<li><strong>Legal reasons:</strong> if the law requires it, or to protect the safety of users or the service.</li>
</ul>
<p>Your data may be processed on servers outside your country. We protect it with the safeguards described here.</p>

<h2>How we protect it</h2>
<p>Encrypted connections (HTTPS), encrypted storage of secrets, separation between workspaces, role-based access, optional and enforceable two-factor login, rate limits and audit records. No method is perfectly secure; we will tell you without undue delay if a breach affects your data, as the law requires.</p>

<h2>How long we keep it</h2>
<p>We keep your data while your account exists. When you ask us to delete your account, we delete your personal data within 30 days, except where the law requires us to keep something longer. Backups are overwritten on a rolling basis.</p>

<h2>Your choices and rights</h2>
<p>You can see and change most of your data in your workspace. You can ask us to access, correct or delete your personal data, or withdraw consent, by emailing <a href="mailto:info@chetanbuilds.com">info@chetanbuilds.com</a> from your account email. You can disconnect Google or Facebook sign-in in Account security at any time, and remove OutraQHQ from your Google or Facebook account settings. See <a href="{{ route('legal.deletion') }}">Data deletion</a>.</p>

<h2>Cookies</h2>
<p>We use only the cookies needed to sign you in and protect forms (session and security cookies). We do not use advertising or tracking cookies.</p>

<h2>Children</h2>
<p>OutraQHQ is a business service and is not meant for anyone under 18.</p>

<h2>Changes and contact</h2>
<p>We will post changes here and update the date above; for important changes we will also email account owners. Questions or complaints (grievance officer): Chetan Sharma, <a href="mailto:info@chetanbuilds.com">info@chetanbuilds.com</a>, VPO Morni Hills, Panchkula, Haryana 134205, India. We reply within 30 days.</p>
@endsection
