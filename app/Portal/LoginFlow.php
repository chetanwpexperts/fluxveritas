<?php
namespace App\Portal;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Finishes any sign-in (password, Google, Facebook): two-factor login still applies. */
final class LoginFlow
{
    public static function complete(Request $request, User $user): RedirectResponse
    {
        $request->session()->regenerate();
        if (TwoFactor::enabled($user)) {
            $request->session()->put('two_factor_login', ['id' => $user->id, 'at' => time(), 'tries' => 0]);
            return redirect()->route('two-factor.challenge');
        }
        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->intended(route('dashboard'));
    }
}
