<?php
namespace App\Http\Controllers;

use App\Portal\ActivityFeed;
use Illuminate\Http\Request;

final class ActivityController extends Controller
{
    public function index(Request $request, ActivityFeed $feed)
    {
        abort_unless($request->user()->is_active && $request->user()->role === 'owner', 403);
        $days = (int) $request->query('days', 1);
        if (!in_array($days, ActivityFeed::PERIODS, true)) {
            $days = 1;
        }
        $result = $feed->recent((int) $request->user()->organization_id, $days);
        return view('portal.activity', ['items' => $result['items'], 'counts' => $result['counts'], 'days' => $days]);
    }
}
