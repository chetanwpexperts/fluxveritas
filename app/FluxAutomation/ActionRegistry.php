<?php
namespace App\FluxAutomation;
use App\Models\WorkflowRun;
use Illuminate\Support\Facades\DB;
final class ActionRegistry {
    public const ACTIONS=['create_review_item'=>'Create internal review item'];
    // All current actions must be transactional, idempotent and local.
    public function execute(string $action,WorkflowRun $run): void {
        if ($action!=='create_review_item') { throw new \InvalidArgumentException('Unsupported action.'); }
        DB::table('workflow_review_items')->insertOrIgnore([
            'workflow_run_id'=>$run->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
    }
}
