<?php
namespace App\FluxAutomation;
use App\Models\BusinessRule;
use App\Models\Workflow;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
final class TemplateCatalog {
    public const TEMPLATES=[
        'sync-failure'=>['name'=>'Integration failure review','description'=>'Review failed synchronization attempts before problems accumulate.','condition'=>'sync_failed','source_type'=>null,'event_kind'=>null,'window_hours'=>24,'threshold'=>1],
        'repository-idle'=>['name'=>'Repository activity review','description'=>'Review an absence of observed GitHub commit events. A quiet repository is not proof of a problem.','condition'=>'event_below','source_type'=>'github','event_kind'=>'commit','window_hours'=>48,'threshold'=>1],
        'webhook-volume'=>['name'=>'Webhook volume review','description'=>'Review unusually high observed inbound event volume using a threshold you choose.','condition'=>'event_at_least','source_type'=>'webhook','event_kind'=>null,'window_hours'=>24,'threshold'=>100],
        'rest-idle'=>['name'=>'REST activity review','description'=>'Review a lack of observed REST events. Check the connection and expected activity before drawing conclusions.','condition'=>'event_below','source_type'=>'rest','event_kind'=>null,'window_hours'=>24,'threshold'=>1],
    ];
    public function get(string $key): array {
        abort_unless(isset(self::TEMPLATES[$key]),404);
        return self::TEMPLATES[$key];
    }
    public function install(int $org,string $key,array $data): Workflow {
        $template=$this->get($key);
        return DB::transaction(function()use($org,$template,$data){
            Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            abort_if(BusinessRule::where('organization_id',$org)->count()>=50,422,'Maximum 50 rules.');
            abort_if(BusinessRule::where('organization_id',$org)->where('name',$data['name'])->exists(),422,'A rule with this name already exists. Choose another name.');
            $rule=BusinessRule::create([
                'organization_id'=>$org,'name'=>$data['name'],
                'condition'=>$template['condition'],'source_type'=>$template['source_type'],'event_kind'=>$template['event_kind'],
                'window_hours'=>$data['window_hours'],'threshold'=>$data['threshold'],
                'enabled'=>true,'next_evaluation_at'=>now(),
            ]);
            return Workflow::create(['business_rule_id'=>$rule->id,'name'=>$data['name'],'action'=>'create_review_item',
                'requires_approval'=>true,'enabled'=>true]);
        });
    }
}
