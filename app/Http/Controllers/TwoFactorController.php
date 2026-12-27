<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Portal\Totp;
use App\Portal\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class TwoFactorController extends Controller
{
    private const PENDING_SECONDS = 300;
    private const MAX_TRIES = 5;

    // ---- Login challenge (guest) ----
    public function challenge(Request $request)
    {
        abort_unless($this->pending($request), 404);
        return response()->view('portal.two-factor-challenge')->header('Cache-Control', 'no-store');
    }

    public function answer(Request $request)
    {
        $pending = $this->pending($request);
        if (!$pending) {
            return redirect()->route('login')->withErrors(['email' => 'Your sign-in expired. Sign in again.']);
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        if (!TwoFactor::verify((int) $pending['id'], $data['code'])) {
            $pending['tries']++;
            if ($pending['tries'] >= self::MAX_TRIES) {
                $request->session()->forget('two_factor_login');
                return redirect()->route('login')->withErrors(['email' => 'Too many wrong codes. Sign in again.']);
            }
            $request->session()->put('two_factor_login', $pending);
            return back()->withErrors(['code' => 'That code is not valid. Try the newest code from your app, or a recovery code.']);
        }
        $user = User::where('id', $pending['id'])->where('is_active', true)->first();
        $request->session()->forget('two_factor_login');
        abort_unless($user, 403);
        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->intended(route('dashboard'));
    }

    private function pending(Request $request): ?array
    {
        $p = $request->session()->get('two_factor_login');
        if (!is_array($p) || !isset($p['id'], $p['at'], $p['tries']) || time() - (int) $p['at'] > self::PENDING_SECONDS) {
            $request->session()->forget('two_factor_login');
            return null;
        }
        return $p;
    }

    // ---- Setup (signed in) ----
    public function start(Request $request)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        abort_unless($request->user()->hasVerifiedEmail(), 403, 'Verify your email address first.');
        TwoFactor::begin($request->user());
        return redirect()->route('account.security')->with('status', 'Scan the key into your authenticator app, then enter a code to finish.');
    }

    public function confirm(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:16']]);
        $codes = TwoFactor::confirm($request->user(), $data['code']);
        if ($codes === null) {
            return back()->withErrors(['code' => 'That code is not valid. Check the time on your phone and try the newest code.']);
        }
        return response()->view('portal.two-factor-codes', ['codes' => $codes, 'fresh' => true])->header('Cache-Control', 'no-store');
    }

    public function recovery(Request $request)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        return response()->view('portal.two-factor-codes', ['codes' => TwoFactor::regenerate($request->user()), 'fresh' => false])->header('Cache-Control', 'no-store');
    }

    public function disable(Request $request)
    {
        $data = $request->validate(['current_password' => ['required', 'current_password'], 'code' => ['required', 'string', 'max:32']]);
        $user = $request->user();
        abort_unless(TwoFactor::enabled($user), 409);
        if ($this->workspaceRequires($user) || $user->is_platform_admin) {
            return back()->withErrors(['code' => $user->is_platform_admin ? 'Platform admins must keep two-factor login on.' : 'Your workspace requires two-factor login.']);
        }
        if (!TwoFactor::verify($user->id, $data['code'])) {
            return back()->withErrors(['code' => 'That code is not valid.']);
        }
        TwoFactor::disable($user);
        return redirect()->route('account.security')->with('status', 'Two-factor login is off.');
    }

    public function cancel(Request $request)
    {
        abort_if(TwoFactor::enabled($request->user()), 409);
        TwoFactor::disable($request->user());
        return redirect()->route('account.security')->with('status', 'Setup cancelled.');
    }

    public function requireForWorkspace(Request $request)
    {
        $user = $request->user();
        abort_unless($user->role === 'owner', 403);
        $data = $request->validate(['required' => ['required', 'boolean'], 'current_password' => ['required', 'current_password']]);
        $on = (bool) $data['required'];
        if ($on && !TwoFactor::enabled($user)) {
            return back()->withErrors(['required' => 'Turn on two-factor login for your own account first.']);
        }
        DB::transaction(function () use ($user, $on) {
            $row = DB::table('organizations')->where('id', $user->organization_id)->lockForUpdate()->first(['settings']);
            $settings = json_decode((string) $row->settings, true) ?: [];
            $settings['require_two_factor'] = $on;
            DB::table('organizations')->where('id', $user->organization_id)->update(['settings' => json_encode($settings, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        });
        return back()->with('status', $on ? 'Everyone in this workspace now needs two-factor login.' : 'Two-factor login is now optional in this workspace.');
    }

    public static function workspaceRequires(User $user): bool
    {
        $settings = json_decode((string) DB::table('organizations')->where('id', $user->organization_id)->value('settings'), true) ?: [];
        return ($settings['require_two_factor'] ?? false) === true;
    }

    public static function setupDetails(User $user): ?array
    {
        $secret = TwoFactor::pendingSecret($user);
        return $secret ? ['secret' => trim(chunk_split($secret, 4, ' ')), 'uri' => Totp::uri($secret, $user->email)] : null;
    }
}
