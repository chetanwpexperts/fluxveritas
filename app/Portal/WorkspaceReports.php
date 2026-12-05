<?php
namespace App\Portal;
use App\Models\User;
use App\FluxIntelligence\EventFeed;
use Illuminate\Support\Facades\DB;
final class WorkspaceReports {
    public function __construct(private ProjectAccess $access,private EventFeed $feed,private CommandCenter $center){}
    public function available(User $user): array {
        $types=['projects'=>'Project status totals'];
        if(Permissions::allows($user,'analytics.read')){$types['activity']='Observed events by source';}
        if($user->role==='owner'){$types['operations']='Operational attention counts';}
        return $types;
    }
    public function build(User $user,string $type,int $days): array {
        abort_unless($user->is_active&&$user->organization_id,403);
        abort_unless(array_key_exists($type,$this->available($user)),403);
        abort_unless(in_array($days,[7,30,90],true),422);
        $rows=[];
        $scope='Current accessible project records';
        if($type==='projects'){
            $projects=$this->access->projects($user);
            $counts=DB::table('tasks')->whereIn('project_id',(clone $projects)->select('id'))->select('status')->selectRaw('count(*) as total')->groupBy('status')->pluck('total','status');
            foreach(['active','archived'] as $status){$rows[]=['Projects: '.$status,(clone $projects)->where('status',$status)->count()];}
            foreach(['pending','in_progress','completed'] as $status){$rows[]=['Tasks: '.$status,(int)($counts[$status]??0)];}
        }elseif($type==='activity'){
            $scope="Last $days UTC calendar days";
            $summary=$this->feed->summary((int)$user->organization_id,$days);
            $rows[]=['Total observed events',$summary['total']];
            foreach($summary['sources'] as $source){$rows[]=['Source: '.$source->source_type,(int)$source->total];}
        }else{
            $scope='Current organization operational snapshot';
            $ops=$this->center->snapshot($user)['operations'];
            foreach(['connections'=>'Polling connections','unverified'=>'Unverified connections','webhooks'=>'Webhook sources','failed_syncs'=>'Latest failed syncs','open_alerts'=>'Unacknowledged alerts','approvals'=>'Pending approvals','queued'=>'Queued workflows'] as $key=>$label){$rows[]=[$label,$ops[$key]];}
        }
        return ['title'=>$this->available($user)[$type],'scope'=>$scope,'at'=>now()->utc()->toIso8601String(),'rows'=>$rows];
    }
    public static function csvCell(string $value): string {
        // Neutralize spreadsheet formula prefixes, including whitespace/control prefixes.
        return preg_match('/\A(?:[\x00-\x20]*[=+@-]|[\t\r\n])/',$value)?"'".$value:$value;
    }
}
