<?php
namespace App\Portal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Query\Builder;
final class EntityMapping {
    public const TYPES=['project','customer','service','process'];
    public const RECORD_TYPES=['project','poll_event','webhook_event','connection','webhook_source'];
    public const RELATIONSHIPS=['related_to','evidence_for','source_for'];
    public function scope(User $user): Builder {
        abort_unless($user->is_active&&$user->organization_id&&$user->role==='owner',403);
        return DB::table('business_entities')->where('organization_id',$user->organization_id);
    }
    private function records(User $user,string $type): Builder {
        $this->scope($user);$org=(int)$user->organization_id;
        return match($type){
            'project'=>DB::table('projects as r')->where('r.organization_id',$org)->select('r.id','r.name as label'),
            'connection'=>DB::table('tool_connections as r')->where('r.organization_id',$org)->select('r.id','r.resource as label'),
            'webhook_source'=>DB::table('webhook_sources as r')->where('r.organization_id',$org)->select('r.id','r.name as label'),
            'poll_event'=>DB::table('integration_events as r')->join('tool_connections as c','c.id','=','r.tool_connection_id')->where('c.organization_id',$org)->select('r.id','r.external_id as label','r.kind','r.occurred_at','c.resource as source','c.id as source_id')->selectRaw("'connection' as source_type"),
            'webhook_event'=>DB::table('webhook_events as r')->join('webhook_sources as s','s.id','=','r.webhook_source_id')->where('s.organization_id',$org)->select('r.id','r.external_id as label','r.kind','r.occurred_at','s.name as source','s.id as source_id')->selectRaw("'webhook_source' as source_type"),
            default=>throw new \InvalidArgumentException('Unknown record type.'),
        };
    }
    public function candidates(User $user,string $type,?int $id=null): array {
        $q=$this->records($user,$type);
        if($id!==null){$q->where('r.id',$id);}
        return $q->orderByDesc('r.id')->limit(25)->get()->all();
    }
    public function resolve(User $user,string $type,int $id): ?object {
        return $this->records($user,$type)->where('r.id',$id)->first();
    }
    public function create(User $user,array $data): int {
        $scope=$this->scope($user);
        return DB::transaction(function()use($user,$scope,$data){
            DB::table('organizations')->where('id',$user->organization_id)->lockForUpdate()->first();
            abort_if($scope->count()>=200,422,'Maximum 200 entities.');
            return DB::table('business_entities')->insertGetId([
                'organization_id'=>$user->organization_id,'created_by'=>$user->id,'name'=>$data['name'],'type'=>$data['type'],'created_at'=>now(),'updated_at'=>now()]);
        });
    }
    public function link(User $user,int $entityId,array $data): void {
        DB::transaction(function()use($user,$entityId,$data){
            $entity=$this->scope($user)->where('id',$entityId)->lockForUpdate()->first();
            abort_unless($entity,404);
            $record=$this->resolve($user,$data['record_type'],(int)$data['record_id']);
            abort_unless($record,404);
            $links=DB::table('business_entity_links')->where('business_entity_id',$entityId);
            abort_if((clone $links)->where('record_type',$data['record_type'])->where('record_id',$record->id)->exists(),409,'Record already linked.');
            abort_if($links->count()>=100,422,'Maximum 100 links per entity.');
            DB::table('business_entity_links')->insert([
                'business_entity_id'=>$entityId,'created_by'=>$user->id,'record_type'=>$data['record_type'],'record_id'=>$record->id,
                'relationship'=>$data['relationship'],'label_at_link'=>$record->label,'created_at'=>now(),'updated_at'=>now()]);
        });
    }
    public function unlink(User $user,int $entityId,int $linkId): void {
        DB::transaction(function()use($user,$entityId,$linkId){
            abort_unless($this->scope($user)->where('id',$entityId)->lockForUpdate()->first(),404);
            abort_unless(DB::table('business_entity_links')->where('business_entity_id',$entityId)->where('id',$linkId)->delete(),404);
        });
    }
    public function links(User $user,int $entityId): array {
        abort_unless($this->scope($user)->where('id',$entityId)->exists(),404);
        $links=DB::table('business_entity_links')->where('business_entity_id',$entityId)->orderBy('id')->limit(100)->get();
        // Batch by allowlisted type, avoiding a query for each record.
        $resolved=[];
        foreach($links->groupBy('record_type') as $type=>$group){
            $resolved[$type]=$this->records($user,$type)->whereIn('r.id',$group->pluck('record_id'))->get()->keyBy('id');
        }
        return $links->map(fn($link)=>['link'=>$link,'record'=>$resolved[$link->record_type]->get($link->record_id)])->all();
    }
}
