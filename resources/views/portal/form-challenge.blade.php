@php($challenge=app(\App\Portal\FormChallenge::class)->issue(request(),$purpose))
<fieldset class="form-challenge" data-purpose="{{ $purpose }}" data-refresh-url="{{ route('form.challenge') }}">
<legend>Security verification</legend>
<p>Enter the six characters shown below. The code expires in five minutes.</p>
<input type="hidden" name="challenge_id" value="{{ $challenge['id'] }}">
<div class="captcha-row">
<img class="captcha-image" src="data:image/png;base64,{{ $challenge['image'] }}" width="300" height="88" alt="Visual security challenge. Use the accessible question option if needed.">
<button type="button" class="secondary captcha-refresh" data-challenge-refresh aria-label="Refresh security code">↻</button>
</div>
<p data-challenge-question hidden></p>
<label>Security code<input name="challenge_answer" required maxlength="6" autocomplete="off" autocapitalize="characters" spellcheck="false"></label>
<div hidden aria-hidden="true"><label>Website URL<input name="website_url" tabindex="-1" autocomplete="off"></label></div>
<button type="button" class="secondary" data-challenge-text>Use accessible question</button>
<p data-challenge-status role="status"></p>
</fieldset>
<script src="{{ \App\Portal\AssetVersion::url('js/form-challenge.js') }}" defer></script>
