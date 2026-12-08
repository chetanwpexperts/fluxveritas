<?php
namespace App\Portal;
use App\Models\BusinessDecision;
use App\Models\BusinessDecisionReview;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class BusinessMemory {
    public function __construct(private EvidenceEngine $evidence){}
    public function scope(User $user){
        abort_unless($user->is_active&&$user->organization_id&&$user->role==='owner',403);
        return BusinessDecision::where('organization_id',$user->organization_id);
    }
    private function capture(User $user,string $key): array {
        $scan=$this->evidence->scan($user);
        $finding=collect($scan['findings'])->firstWhere('key',$key);
        // Retain evidence descriptors, never absolute URLs or credentials.
        if($finding!==null){
            $finding['records']=array_map(fn($r)=>array_intersect_key($r,array_flip(['reference','label','detail','provenance'])),$finding['records']);
        }
        return ['schema'=>1,'generated_at'=>$scan['generated_at'],'finding'=>$finding];
    }
    public function create(User $user,array $data): BusinessDecision {
        $scope=$this->scope($user);
        $snapshot=$this->capture($user,$data['finding_key']);
        abort_unless($snapshot['finding']!==null,422,'Finding no longer matches. Refresh the evidence center.');
        return DB::transaction(function()use($user,$scope,$data,$snapshot){
            Organization::whereKey($user->organization_id)->lockForUpdate()->firstOrFail();
            abort_if($scope->count()>=1000,422,'Maximum 1000 decision records per workspace.');
            return BusinessDecision::create([
                'organization_id'=>$user->organization_id,'created_by'=>$user->id,'title'=>$data['title'],
                'rationale'=>$data['rationale'],'intended_outcome'=>$data['intended_outcome'],
                'review_due_date'=>$data['review_due_date']??null,'finding_key'=>$data['finding_key'],
                'evidence_snapshot'=>$snapshot,'captured_at'=>$snapshot['generated_at'],'status'=>'open',
            ]);
        });
    }
    public function review(User $user,int $id,array $data): void {
        $initial=$this->scope($user)->findOrFail($id);
        abort_unless($initial->status==='open',409,'Decision already reviewed.');
        $snapshot=$this->capture($user,$initial->finding_key);
        DB::transaction(function()use($user,$id,$data,$snapshot){
            $decision=$this->scope($user)->lockForUpdate()->findOrFail($id);
            abort_unless($decision->status==='open',409,'Decision already reviewed.');
            BusinessDecisionReview::create(['business_decision_id'=>$id,'reviewed_by'=>$user->id,
                'outcome'=>$data['outcome'],'notes'=>$data['notes'],'evidence_snapshot'=>$snapshot,
                'captured_at'=>$snapshot['generated_at'],'created_at'=>now()]);
            $decision->update(['status'=>'reviewed']);
        });
    }
}
