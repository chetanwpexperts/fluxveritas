<?php
declare(strict_types=1);

namespace App\Modules\Goals\Infrastructure;

use App\FluxIntelligence\EventFeed;
use App\Modules\Goals\Contracts\GoalMeasurementReader;
use Illuminate\Support\Facades\DB;

/** Read-only adapter; every query is scoped by the authorized organization ID. */
final class DatabaseGoalMeasurementReader implements GoalMeasurementReader
{
    public function __construct(private readonly EventFeed $feed) {}

    public function measure(int $organizationId, string $metric, \DateTimeImmutable $now): array
    {
        if ($organizationId <= 0) {
            throw new \InvalidArgumentException('Invalid organization');
        }
        $org = $organizationId;
        $now = $now->setTimezone(new \DateTimeZone('UTC'));
        $coverage='observed_records';$value=null;
        switch($metric){
            case 'overdue_tasks':
            case 'completed_tasks':
                $projects=DB::table('projects')->where('organization_id',$org)->where('status','active');
                $tasks=DB::table('tasks')->whereIn('project_id',(clone $projects)->select('id'));
                if(!$projects->exists()){$coverage='no_source';break;}
                $value=$metric==='overdue_tasks'
                    ?$tasks->whereIn('status',['pending','in_progress'])->where('due_date','<',$now->format('Y-m-d'))->count()
                    :$tasks->where('status','completed')->count();
                break;
            case 'failed_syncs':
                $connections=DB::table('tool_connections')->where('organization_id',$org);
                $latest=DB::table('sync_runs')->whereIn('tool_connection_id',(clone $connections)->select('id'))->selectRaw('max(id)')->groupBy('tool_connection_id');
                $runs=DB::table('sync_runs')->whereIn('id',$latest);
                if(!(clone $runs)->exists()){$coverage='no_source';break;}
                if((clone $connections)->count()!==(clone $runs)->count()||(clone $connections)->whereNull('last_synced_at')->exists()){$coverage='partial_source';}
                $value=(clone $runs)->where('status','failed')->count();
                break;
            case 'pending_approvals':
                $workflows=DB::table('workflows as f')->join('business_rules as r','r.id','=','f.business_rule_id')->where('r.organization_id',$org);
                if(!(clone $workflows)->exists()){$coverage='no_source';break;}
                $value=DB::table('workflow_runs as w')->whereIn('w.workflow_id',$workflows->select('f.id'))->where('w.status','awaiting_approval')->count();
                break;
            case 'observed_events':
                $base=$this->feed->query($org);
                if(!(clone $base)->exists()){$coverage='no_source';break;}
                $end=$now->setTime(0,0);
                $value=$base->where('occurred_at','>=',$end->modify('-7 days'))->where('occurred_at','<',$end)->count();
                // Stored records alone cannot prove source completeness.
                $coverage='partial_source';
                break;
            default:
                throw new \InvalidArgumentException('Unknown goal metric');
        }
        return ['observed_value'=>$value,'coverage'=>$coverage];
    }
}
