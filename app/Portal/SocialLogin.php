<?php
namespace App\Portal;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sign-in with Google (OpenID Connect, PKCE) and Facebook (OAuth 2.0), without extra
 * packages. Only the provider's user ID, name and email are read; no tokens are stored.
 */
final class SocialLogin
{
    public const PROVIDERS = ['google', 'facebook'];

    public static function configured(string $provider): bool
    {
        return in_array($provider, self::PROVIDERS, true)
            && filled(config("services.$provider.client_id")) && filled(config("services.$provider.client_secret"));
    }

    /** @return list<string> */
    public static function available(): array
    {
        return array_values(array_filter(self::PROVIDERS, fn ($p) => self::configured($p)));
    }

    public static function callbackUrl(string $provider): string
    {
        return route('social.callback', $provider);
    }

    /** Builds the provider URL and keeps state (and the PKCE verifier) in the session. */
    public static function authorizeUrl(Request $request, string $provider, string $intent): string
    {
        $state = Str::random(40);
        $verifier = Str::random(64);
        $request->session()->put('social_auth', ['provider' => $provider, 'state' => $state, 'verifier' => $verifier, 'intent' => $intent, 'at' => time()]);
        if ($provider === 'google') {
            return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
                'client_id' => config('services.google.client_id'), 'redirect_uri' => self::callbackUrl('google'),
                'response_type' => 'code', 'scope' => 'openid email profile', 'state' => $state, 'prompt' => 'select_account',
                'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
            ]);
        }
        return 'https://www.facebook.com/dialog/oauth?'.http_build_query([
            'client_id' => config('services.facebook.client_id'), 'redirect_uri' => self::callbackUrl('facebook'),
            'response_type' => 'code', 'scope' => 'email,public_profile', 'state' => $state,
        ]);
    }

    /**
     * Checks state, exchanges the code and reads the profile.
     *
     * @return array{provider:string,id:string,email:?string,email_verified:bool,name:string,intent:string}
     */
    public static function finish(Request $request, string $provider): array
    {
        $saved = $request->session()->pull('social_auth');
        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');
        if (!is_array($saved) || ($saved['provider'] ?? null) !== $provider || time() - (int) ($saved['at'] ?? 0) > 600
            || $state === '' || !hash_equals((string) $saved['state'], $state) || $code === '' || strlen($code) > 2048) {
            throw new RuntimeException('Sign-in expired or was not started here. Please try again.');
        }
        if ($provider === 'google') {
            $token = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'code' => $code, 'client_id' => config('services.google.client_id'), 'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => self::callbackUrl('google'), 'grant_type' => 'authorization_code', 'code_verifier' => $saved['verifier'],
            ]);
            $access = $token->successful() ? $token->json('access_token') : null;
            if (!is_string($access) || $access === '') {
                throw new RuntimeException('Google sign-in failed. Please try again.');
            }
            $me = Http::withToken($access)->timeout(10)->get('https://openidconnect.googleapis.com/v1/userinfo');
            $id = $me->json('sub');
            if (!$me->successful() || !is_string($id) || $id === '') {
                throw new RuntimeException('Google sign-in failed. Please try again.');
            }
            return ['provider' => 'google', 'id' => $id, 'email' => self::cleanEmail($me->json('email')),
                'email_verified' => $me->json('email_verified') === true, 'name' => self::cleanName($me->json('name')), 'intent' => (string) $saved['intent']];
        }
        $token = Http::timeout(10)->get('https://graph.facebook.com/oauth/access_token', [
            'client_id' => config('services.facebook.client_id'), 'client_secret' => config('services.facebook.client_secret'),
            'redirect_uri' => self::callbackUrl('facebook'), 'code' => $code,
        ]);
        $access = $token->successful() ? $token->json('access_token') : null;
        if (!is_string($access) || $access === '') {
            throw new RuntimeException('Facebook sign-in failed. Please try again.');
        }
        $me = Http::timeout(10)->get('https://graph.facebook.com/me', [
            'fields' => 'id,name,email', 'access_token' => $access,
            'appsecret_proof' => hash_hmac('sha256', $access, (string) config('services.facebook.client_secret')),
        ]);
        $id = $me->json('id');
        if (!$me->successful() || !is_string($id) || !preg_match('/\A[0-9]{1,40}\z/', $id)) {
            throw new RuntimeException('Facebook sign-in failed. Please try again.');
        }
        // Facebook's email is not treated as proof of ownership: it is never used to sign in to an existing account.
        return ['provider' => 'facebook', 'id' => $id, 'email' => self::cleanEmail($me->json('email')),
            'email_verified' => false, 'name' => self::cleanName($me->json('name')), 'intent' => (string) $saved['intent']];
    }

    private static function cleanEmail(mixed $email): ?string
    {
        return is_string($email) && strlen($email) <= 255 && filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : null;
    }

    private static function cleanName(mixed $name): string
    {
        $name = is_string($name) ? trim(preg_replace('/\s+/u', ' ', $name) ?? '') : '';
        return mb_substr($name, 0, 150);
    }
}
