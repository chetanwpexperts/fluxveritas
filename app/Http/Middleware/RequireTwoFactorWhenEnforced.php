<?php
namespace App\Http\Middleware;

use App\Http\Controllers\TwoFactorController;
use App\Portal\TwoFactor;
use Closure;
use Illuminate\Http\Request;

/** When a workspace owner requires two-factor login, members without it are sent to set it up first. */
final class RequireTwoFactorWhenEnforced
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && !TwoFactor::enabled($user) && TwoFactorController::workspaceRequires($user)) {
            return redirect()->route('account.security')->with('status', 'Your workspace requires two-factor login. Turn it on to continue.');
        }
        return $next($request);
    }
}
