<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use App\Models\Organization;
class RequireActiveOrganization
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user && $user->is_active && $user->organization_id &&
            Organization::whereKey($user->organization_id)->exists(), 403);
        return $next($request);
    }
}
