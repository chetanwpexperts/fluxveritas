@php($challenge=app(\App\Portal\FormChallenge::class)->issue(request(),$purpose))
<fieldset class="form-challenge">
<legend>Security verification</legend>
<p>To help prevent automated submissions, solve this question. The challenge expires in five minutes.</p>
<input type="hidden" name="challenge_id" value="{{ $challenge['id'] }}">
<label>What is {{ $challenge['left'] }} + {{ $challenge['right'] }}?
<input name="challenge_answer" required inputmode="numeric" pattern="[0-9]{1,3}" maxlength="3" autocomplete="off"></label>
<div hidden aria-hidden="true"><label>Website URL<input name="website_url" tabindex="-1" autocomplete="off"></label></div>
<button type="button" class="secondary" data-challenge-refresh>New question</button>
</fieldset>
<script src="{{ asset('js/form-challenge.js') }}" defer></script>
