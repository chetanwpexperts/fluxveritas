<?php
namespace App\Http\Controllers;

use App\Portal\AutomationPause;
use Illuminate\Http\Request;

final class AutomationPauseController extends Controller
{
    private function org(Request $request): int
    {
        abort_unless($request->user()->is_active && $request->user()->role === 'owner', 403);
        return (int) $request->user()->organization_id;
    }

    public function index(Request $request, AutomationPause $pause)
    {
        $org = $this->org($request);
        return view('portal.ai-control', ['state' => $pause->state($org), 'history' => $pause->history($org),
            'approvalEmails' => app(\App\Portal\ApprovalNotices::class)->enabled($org)]);
    }

    public function approvalEmails(Request $request, \App\Portal\ApprovalNotices $notices)
    {
        $org = $this->org($request);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $notices->setEnabled($org, (bool) $data['enabled']);
        return redirect()->route('control.index')->with('status', $data['enabled']
            ? 'Owners will get an email when something needs approval.'
            : 'Approval emails are off. Pending requests still show in OutraqHQ.');
    }

    public function pause(Request $request, AutomationPause $pause)
    {
        $this->org($request);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200'], 'confirm' => ['accepted']]);
        $changed = $pause->pause($request->user(), $data['reason']);
        return redirect()->route('control.index')->with('status', $changed
            ? 'All AI and automation are paused. Nothing new will run until you resume.'
            : 'AI and automation were already paused.');
    }

    public function resume(Request $request, AutomationPause $pause)
    {
        $this->org($request);
        $request->validate(['confirm' => ['accepted']]);
        $changed = $pause->resume($request->user());
        return redirect()->route('control.index')->with('status', $changed
            ? 'AI and automation resumed. Queued work will continue on the next scheduled run.'
            : 'AI and automation were already running.');
    }
}
