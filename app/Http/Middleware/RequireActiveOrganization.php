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
        abort_unless($user && $user->is_active && $user->organization_id, 403);
        $org = Organization::whereKey($user->organization_id)->first(['id', 'suspended_at']);
        abort_unless($org, 403);
        abort_if($org->suspended_at !== null, 403, 'This workspace is suspended. Contact support at info@chetanbuilds.com.');
        return $next($request);
    }
}
