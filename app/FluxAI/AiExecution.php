<?php
namespace App\FluxAI;
use App\Integrations\AiGateway;
use App\Integrations\ProviderCatalog;
use App\Models\AiRun;
use App\Models\IntegrationConnection;
use App\Models\Organization;
use App\Models\User;
use App\FluxIntelligence\EventFeed;
use Illuminate\Support\Facades\DB;
final class AiExecution {
    public function __construct(private AiGateway $gateway,private EventFeed $feed,private \App\Portal\AutomationPause $pause){}
    public function run(User $user,string $provider,string $purpose,?int $days=null,bool $consent=false): AiRun {
        abort_unless($user->is_active&&$user->role==='owner'&&$user->organization_id,403);
        abort_unless(isset(ProviderCatalog::AI[$provider])&&in_array($purpose,['test','summary'],true),422);
        if($purpose==='summary'){abort_unless($consent&&in_array($days,[7,30,90],true),422);}
        $orgId=(int)$user->organization_id;
        $this->pause->assertRunning($orgId);
        [$run,$connection]=DB::transaction(function()use($orgId,$provider,$purpose,$days){
            $org=Organization::whereKey($orgId)->lockForUpdate()->firstOrFail();
            $connection=IntegrationConnection::where('organization_id',$orgId)->where('provider',$provider)->where('enabled',true)->first();
            abort_unless($connection&&$connection->credential,422,'Connect an AI provider first.');
            $used=AiRun::where('organization_id',$orgId)->where('created_at','>=',now()->utc()->startOfDay())->count();
            abort_if($used >= $org->ai_daily_limit,429,'Daily AI request limit reached.');
            return [AiRun::create(['organization_id'=>$orgId,'provider'=>$provider,'model'=>$connection->model,'purpose'=>$purpose,'days'=>$days,'status'=>'pending']),$connection];
        });
        try {
            $prompt='Reply with OK.';
            if($purpose==='summary'){
                // Only fixed source categories and counts, never arbitrary event labels, names, IDs or raw data.
                $summary=$this->feed->summary($orgId,$days);
                $sources=['github'=>0,'gitlab'=>0,'rest'=>0,'webhook'=>0];
                foreach($summary['sources'] as $row){if(array_key_exists($row->source_type,$sources)){$sources[$row->source_type]=(int)$row->total;}}
                $data=['days'=>$days,'observed_records'=>(int)$summary['total'],'source_counts'=>$sources];
                $prompt='Summarize these aggregate imported event counts in plain text. They are incomplete observed records, not productivity or employee performance. Do not infer individual behavior, invent facts or recommend employment decisions. Mention data coverage limitations. Data: '.json_encode($data,JSON_THROW_ON_ERROR);
            }
            $current=IntegrationConnection::where('organization_id',$orgId)->whereKey($connection->id)->where('enabled',true)->first();
            if(!$current||$current->getRawOriginal('credential')!==$connection->getRawOriginal('credential')||$current->model!==$connection->model){throw new \RuntimeException('Connection changed.');}
            $result=$this->gateway->complete($current,$prompt,$purpose==='test'?16:400);
            if($purpose==='test'){$result['result']=null;}
            $run->update($result+['status'=>'succeeded']);
        }catch(\Throwable){$run->update(['status'=>'failed']);}
        return $run;
    }
}
