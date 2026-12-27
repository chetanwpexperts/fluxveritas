<?php
namespace App\Http\Controllers;

use App\Models\Organization;
use App\Portal\PlanCatalog;
use App\Portal\PlatformAdmin;
use App\Portal\WorkspaceUsage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Platform admin: workspaces, members, plans and suspension. Shows names, emails,
 * plans and counts only; it never opens a workspace's records.
 */
final class PlatformAdminController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:all,active,suspended']]);
        $q = trim((string) ($data['q'] ?? ''));
        $status = $data['status'] ?? 'all';
        $owners = DB::table('users')->select('organization_id', DB::raw('MIN(email) as owner_email'))->where('role', 'owner')->groupBy('organization_id');
        $members = DB::table('users')->select('organization_id', DB::raw('COUNT(*) as members'))->groupBy('organization_id');
        $query = DB::table('organizations as o')
            ->leftJoinSub($owners, 'ow', 'ow.organization_id', '=', 'o.id')
            ->leftJoinSub($members, 'm', 'm.organization_id', '=', 'o.id')
            ->select(['o.id', 'o.name', 'o.slug', 'o.plan', 'o.created_at', 'o.suspended_at', 'o.offer_ends_at', 'ow.owner_email', 'm.members']);
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function ($w) use ($like) {
                $w->where('o.name', 'like', $like)->orWhere('o.slug', 'like', $like)
                    ->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('users as u')->whereColumn('u.organization_id', 'o.id')->where('u.email', 'like', $like));
            });
        }
        if ($status === 'active') {
            $query->whereNull('o.suspended_at');
        } elseif ($status === 'suspended') {
            $query->whereNotNull('o.suspended_at');
        }
        $workspaces = $query->orderByDesc('o.id')->paginate(25)->withQueryString();
        $totals = [
            'workspaces' => DB::table('organizations')->count(),
            'suspended' => DB::table('organizations')->whereNotNull('suspended_at')->count(),
            'users' => DB::table('users')->count(),
            'new_7d' => DB::table('organizations')->where('created_at', '>=', now()->subDays(7))->count(),
            'offer_left' => \App\Portal\LaunchOffer::placesLeft(),
        ];
        $plans = PlanCatalog::PLANS;
        return view('platform.index', compact('workspaces', 'totals', 'q', 'status', 'plans'));
    }

    public function show(Request $request, int $organization)
    {
        $org = Organization::findOrFail($organization);
        [$usage, $limits] = WorkspaceUsage::for($org->id);
        $members = DB::table('users')->where('organization_id', $org->id)->orderBy('id')
            ->paginate(50, ['id', 'name', 'email', 'role', 'is_active', 'email_verified_at', 'created_at']);
        $actions = DB::table('platform_admin_actions as a')->leftJoin('users as u', 'u.id', '=', 'a.admin_id')
            ->where('a.organization_id', $org->id)->orderByDesc('a.id')->limit(30)
            ->get(['a.action', 'a.detail', 'a.target_user_id', 'a.created_at', 'u.email as admin_email']);
        $plans = PlanCatalog::PLANS;
        $plan = PlanCatalog::plan($org->id);
        $own = (int) $request->user()->organization_id === $org->id;
        return view('platform.workspace', compact('org', 'usage', 'limits', 'members', 'actions', 'plans', 'plan', 'own'));
    }

    public function plan(Request $request, PlatformAdmin $admin, int $organization)
    {
        $data = $request->validate(['plan' => ['required', 'string', 'in:'.implode(',', array_keys(PlanCatalog::PLANS))], 'current_password' => ['required', 'current_password']]);
        $changed = $admin->changePlan($request->user(), $organization, $data['plan'], $request->ip());
        return back()->with('status', $changed ? 'Plan changed.' : 'That is already the plan.');
    }

    public function suspend(Request $request, PlatformAdmin $admin, int $organization)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200'], 'current_password' => ['required', 'current_password']]);
        $changed = $admin->suspend($request->user(), $organization, $data['reason'], $request->ip());
        return back()->with('status', $changed ? 'Workspace suspended. Its members are signed out of the workspace and its automations stop.' : 'The workspace was already suspended.');
    }

    public function reactivate(Request $request, PlatformAdmin $admin, int $organization)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $changed = $admin->reactivate($request->user(), $organization, $request->ip());
        return back()->with('status', $changed ? 'Workspace reactivated.' : 'The workspace was already active.');
    }

    public function user(Request $request, PlatformAdmin $admin, int $organization, int $user)
    {
        $data = $request->validate(['active' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:200'], 'current_password' => ['required', 'current_password']]);
        $changed = $admin->setUserActive($request->user(), $organization, $user, (bool) $data['active'], $data['reason'], $request->ip());
        return back()->with('status', $changed ? 'Account updated.' : 'No change was needed.');
    }
}
