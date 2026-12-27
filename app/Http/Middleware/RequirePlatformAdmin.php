<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Platform admin pages answer 404 to everyone else, so their existence is not revealed. */
final class RequirePlatformAdmin
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user && $user->is_active && $user->is_platform_admin, 404);
        if (!\App\Portal\TwoFactor::enabled($user)) {
            return redirect()->route('account.security')->with('status', 'Turn on two-factor login to use platform admin.');
        }
        return $next($request);
    }
}
