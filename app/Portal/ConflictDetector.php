<?php
namespace App\Portal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class ConflictDetector {
    public function __construct(private EntityMapping $mapping){}
    public function scan(User $user,int $id): array {
        $entity=$this->mapping->scope($user)->where('id',$id)->first();
        abort_unless($entity,404);
        $links=$this->mapping->links($user,$id);
        $findings=[];$events=[];$projects=[];$connections=[];
        foreach($links as $item){
            $l=$item['link'];$r=$item['record'];
            $ref=['link_id'=>$l->id,'record_type'=>$l->record_type,'record_id'=>$l->record_id,'label'=>$r?->label??$l->label_at_link];
            if(!$r){
                $findings[]=$this->finding('missing_record','coverage','Linked source record unavailable','The owner-confirmed link no longer resolves to a record in this workspace.','Check whether the source was removed or replaced. Do not assume the remote record was deleted.',[$ref]);continue;
            }
            if($r->label!==$l->label_at_link){
                $findings[]=$this->finding('label_changed','review','Source label changed','The current label differs from the label saved when the relationship was confirmed.','Verify that the relationship is still appropriate; a rename is not proof of an incorrect mapping.',[$ref+['previous_label'=>$l->label_at_link]]);
            }
            if(in_array($l->record_type,['poll_event','webhook_event'],true)){
                $events[]=$ref+['kind'=>$r->kind,'occurred_at'=>$r->occurred_at,'source'=>$r->source,'source_type'=>$r->source_type,'source_id'=>$r->source_id];
            }
            if($l->record_type==='project'){$projects[]=$ref;}
            if($l->record_type==='connection'){$connections[]=$ref;}
        }
        // Compare only events with an exact shared external identifier AND an explicit
        // owner-configured assertion that those two sources use the same ID namespace.
        $pairs=DB::table('entity_source_comparisons')->where('business_entity_id',$id)->orderBy('id')->limit(20)->get();
        foreach($pairs as $pair){
            $availableSources=[];
            foreach($links as $item){
                if($item['record']&&in_array($item['link']->record_type,['connection','webhook_source'],true)){
                    $availableSources[$item['link']->record_type.':'.$item['link']->record_id]=true;
                }
            }
            if(!isset($availableSources[$pair->left_type.':'.$pair->left_id],$availableSources[$pair->right_type.':'.$pair->right_id])){
                $findings[]=$this->finding('comparison_source_unavailable','coverage','Comparison source no longer linked','A confirmed comparison references a source that is no longer available or linked to this entity.','Remove or re-establish the comparison after verifying the source.',[]);continue;
            }
            $left=array_values(array_filter($events,fn($e)=>$e['source_type']===$pair->left_type&&(int)$e['source_id']===(int)$pair->left_id));
            $right=array_values(array_filter($events,fn($e)=>$e['source_type']===$pair->right_type&&(int)$e['source_id']===(int)$pair->right_id));
            $rightById=[];foreach($right as $event){$rightById[$event['label']]=$event;}
            $shared=0;
            foreach($left as $event){
                if(!isset($rightById[$event['label']])){continue;}
                $other=$rightById[$event['label']];$shared++;
                if($event['kind']!==$other['kind']){
                    $findings[]=$this->finding('event_kind_mismatch','conflict','Same asserted event ID has different kinds','Two explicitly comparable sources contain linked events with the same exact external ID but different stored event kinds.','Check event mapping conventions and the shared-ID assumption before correcting a source.',[$event,$other]);
                }
                if(abs(strtotime($event['occurred_at'].' UTC')-strtotime($other['occurred_at'].' UTC'))>300){
                    $findings[]=$this->finding('event_time_mismatch','conflict','Same asserted event ID has different timestamps','Stored occurrence times differ by more than five minutes for linked events sharing an asserted ID namespace.','Verify timestamp semantics, time zones and ingestion mapping.',[$event,$other]);
                }
            }
            if(!$shared){
                $findings[]=$this->finding('no_comparable_events','coverage','No matching linked events for comparison','A confirmed source pair has no exact shared external ID among its currently available linked events.','Link comparable events from both sources. No conclusion about missing remote events is possible.',[]);
            }
        }
        // Existing project integration assignments are a separate declared relationship.
        if($projects&&$connections){
            $mapped=DB::table('project_integrations')->whereIn('project_id',array_column($projects,'record_id'))->whereIn('tool_connection_id',array_column($connections,'record_id'))->get(['project_id','tool_connection_id']);
            foreach($connections as $connection){
                if(!$mapped->contains(fn($m)=>(int)$m->tool_connection_id===(int)$connection['record_id'])){
                    $findings[]=$this->finding('unassigned_connection','review','Linked connection lacks a project integration assignment','This entity links a polling connection and one or more projects, but no matching project integration assignment exists.','Review whether an assignment is intended. Entity links and project assignments serve different purposes.',[$connection]);
                }
            }
        }
        return ['entity'=>$entity,'generated_at'=>now()->utc()->toIso8601String(),'findings'=>$findings,'pairs'=>$pairs,'links'=>$links];
    }
    public function addComparison(User $user,int $id,array $data): void {
        DB::transaction(function()use($user,$id,$data){
            abort_unless($this->mapping->scope($user)->where('id',$id)->lockForUpdate()->first(),404);
            $left=[$data['left_type'],(int)$data['left_id']];$right=[$data['right_type'],(int)$data['right_id']];
            abort_if($left===$right,422,'Choose distinct sources.');
            if($left>$right){[$left,$right]=[$right,$left];}
            foreach([$left,$right] as [$type,$sourceId]){
                abort_unless($this->mapping->resolve($user,$type,$sourceId),404);
                abort_unless(DB::table('business_entity_links')->where('business_entity_id',$id)->where('record_type',$type)->where('record_id',$sourceId)->exists(),422,'Link both sources to this entity first.');
            }
            $q=DB::table('entity_source_comparisons')->where('business_entity_id',$id);
            $identity=['business_entity_id'=>$id,'left_type'=>$left[0],'left_id'=>$left[1],'right_type'=>$right[0],'right_id'=>$right[1]];
            abort_if(DB::table('entity_source_comparisons')->where($identity)->exists(),409);
            abort_if($q->count()>=20,422,'Maximum 20 source comparisons per entity.');
            DB::table('entity_source_comparisons')->insert($identity+['created_by'=>$user->id,'created_at'=>now()]);
        });
    }
    public function removeComparison(User $user,int $id,int $pairId): void {
        DB::transaction(function()use($user,$id,$pairId){
            abort_unless($this->mapping->scope($user)->where('id',$id)->lockForUpdate()->first(),404);
            abort_unless(DB::table('entity_source_comparisons')->where('business_entity_id',$id)->where('id',$pairId)->delete(),404);
        });
    }
    private function finding(string $key,string $category,string $title,string $method,string $recommendation,array $records): array {
        return compact('key','category','title','method','recommendation','records');
    }
}
