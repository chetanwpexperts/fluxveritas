<?php
namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use App\Portal\EmailPolicy;
use App\Portal\LoginFlow;
use App\Portal\SocialLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SocialLoginController extends Controller
{
    private const LABELS = ['google' => 'Google', 'facebook' => 'Facebook'];

    public function redirect(Request $request, string $provider)
    {
        abort_unless(SocialLogin::configured($provider), 404);
        return redirect()->away(SocialLogin::authorizeUrl($request, $provider, $request->user() ? 'link' : 'login'));
    }

    public function callback(Request $request, string $provider)
    {
        abort_unless(SocialLogin::configured($provider), 404);
        $label = self::LABELS[$provider];
        $back = $request->user() ? 'account.security' : 'login';
        if ($request->query('error')) {
            $request->session()->forget('social_auth');
            return redirect()->route($back)->withErrors(['email' => $label.' sign-in was cancelled.']);
        }
        try {
            $profile = SocialLogin::finish($request, $provider);
        } catch (\RuntimeException $e) {
            return redirect()->route($back)->withErrors(['email' => $e->getMessage()]);
        }
        $linked = DB::table('social_accounts')->where('provider', $provider)->where('provider_user_id', $profile['id'])->value('user_id');

        // Connecting from Account security while signed in.
        if ($profile['intent'] === 'link' && $request->user()) {
            $user = $request->user();
            if ($linked && (int) $linked !== $user->id) {
                return redirect()->route('account.security')->withErrors(['email' => 'That '.$label.' account is already connected to another OutraqHQ account.']);
            }
            DB::table('social_accounts')->updateOrInsert(['user_id' => $user->id, 'provider' => $provider], ['provider_user_id' => $profile['id'], 'updated_at' => now(), 'created_at' => now()]);
            return redirect()->route('account.security')->with('status', $label.' is connected. You can now sign in with it.');
        }
        if ($request->user()) {
            return redirect()->route('dashboard');
        }

        if ($linked) {
            $user = User::where('id', $linked)->where('is_active', true)->first();
            if (!$user) {
                return redirect()->route('login')->withErrors(['email' => 'This account is not active.']);
            }
            return LoginFlow::complete($request, $user);
        }
        $email = $profile['email'];
        if ($email === null) {
            return redirect()->route('login')->withErrors(['email' => $label.' did not share an email address. Allow email access, or sign up with email and password.']);
        }
        $existing = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($existing) {
            // Only Google's verified email proves ownership of an existing account.
            if ($provider === 'google' && $profile['email_verified'] && $existing->is_active) {
                DB::table('social_accounts')->insert(['user_id' => $existing->id, 'provider' => 'google', 'provider_user_id' => $profile['id'], 'created_at' => now(), 'updated_at' => now()]);
                if (!$existing->hasVerifiedEmail()) {
                    $existing->forceFill(['email_verified_at' => now()])->save();
                }
                return LoginFlow::complete($request, $existing);
            }
            return redirect()->route('login')->withErrors(['email' => 'An account with this email already exists. Sign in with your password, then connect '.$label.' in Account security.']);
        }
        if (!EmailPolicy::allowed($email)) {
            return redirect()->route('login')->withErrors(['email' => EmailPolicy::MESSAGE]);
        }
        $request->session()->put('social_signup', $profile + ['at' => time()]);
        return redirect()->route('social.finish');
    }

    public function finishForm(Request $request)
    {
        $p = $this->pending($request);
        abort_unless($p, 404);
        return view('portal.social-finish', ['profile' => $p, 'label' => self::LABELS[$p['provider']]]);
    }

    public function finish(Request $request)
    {
        $p = $this->pending($request);
        if (!$p) {
            return redirect()->route('register')->withErrors(['email' => 'Sign-up expired. Please try again.']);
        }
        $data = $request->validate(['organization' => ['required', 'string', 'max:150'], 'name' => ['required', 'string', 'max:150']]);
        if (User::whereRaw('LOWER(email) = ?', [$p['email']])->exists() || DB::table('social_accounts')->where('provider', $p['provider'])->where('provider_user_id', $p['id'])->exists()) {
            $request->session()->forget('social_signup');
            return redirect()->route('login')->withErrors(['email' => 'An account already exists. Please sign in.']);
        }
        $user = DB::transaction(function () use ($data, $p) {
            $org = Organization::create([
                'name' => $data['organization'],
                'slug' => Str::limit(Str::slug($data['organization']) ?: 'organization', 100, '').'-'.Str::uuid(),
            ]);
            // No password is known yet; the owner can set one with "Forgot password".
            $user = new User(['name' => $data['name'], 'email' => $p['email'], 'password' => Str::random(64)]);
            $user->organization_id = $org->id; $user->role = 'owner'; $user->is_active = true;
            if ($p['email_verified']) {
                $user->email_verified_at = now();
            }
            $user->save();
            DB::table('social_accounts')->insert(['user_id' => $user->id, 'provider' => $p['provider'], 'provider_user_id' => $p['id'], 'created_at' => now(), 'updated_at' => now()]);
            return $user;
        });
        $request->session()->forget('social_signup');
        if ($user->hasVerifiedEmail() && \App\Portal\LaunchOffer::request((int) $user->organization_id, $user->email)) {
            \App\Portal\PlatformAdmin::notifyOfferRequest((int) $user->organization_id);
        }
        return LoginFlow::complete($request, $user);
    }

    public function disconnect(Request $request, string $provider)
    {
        abort_unless(in_array($provider, SocialLogin::PROVIDERS, true), 404);
        DB::table('social_accounts')->where('user_id', $request->user()->id)->where('provider', $provider)->delete();
        return redirect()->route('account.security')->with('status', self::LABELS[$provider].' is disconnected. Sign in with your email and password (use "Forgot password" if you never set one).');
    }

    private function pending(Request $request): ?array
    {
        $p = $request->session()->get('social_signup');
        if (!is_array($p) || time() - (int) ($p['at'] ?? 0) > 900 || !isset($p['provider'], $p['id'], $p['email'])) {
            $request->session()->forget('social_signup');
            return null;
        }
        return $p;
    }
}
