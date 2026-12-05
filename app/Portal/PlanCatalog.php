<?php
namespace App\Portal;
use Illuminate\Support\Facades\DB;
final class PlanCatalog {
    public const PLANS=[
        'free'=>['label'=>'Free','limits'=>['connections'=>10,'webhook_sources'=>10,'mcp_connections'=>3,'events'=>10000,'daily_syncs'=>50,'members'=>10]],
        'team'=>['label'=>'Team pilot','limits'=>['connections'=>30,'webhook_sources'=>30,'mcp_connections'=>10,'events'=>50000,'daily_syncs'=>150,'members'=>30]],
        'business'=>['label'=>'Business pilot','limits'=>['connections'=>50,'webhook_sources'=>50,'mcp_connections'=>20,'events'=>100000,'daily_syncs'=>200,'members'=>100]],
    ];
    public static function plan(int $org): string {
        $plan=DB::table('organizations')->where('id',$org)->value('plan');
        abort_if($plan===null,404);
        return isset(self::PLANS[$plan])?$plan:'free';
    }
    public static function cap(string $key,int $org): int {
        return self::PLANS[self::plan($org)]['limits'][$key];
    }
    public static function assign(int $org,string $plan): void {
        if(!isset(self::PLANS[$plan])){throw new \InvalidArgumentException('Unknown plan.');}
        DB::transaction(function()use($org,$plan){
            $current=DB::table('organizations')->where('id',$org)->lockForUpdate()->first();
            abort_unless($current,404);
            if($current->plan===$plan){return;}
            DB::table('organizations')->where('id',$org)->update(['plan'=>$plan,'updated_at'=>now()]);
            DB::table('workspace_plan_changes')->insert(['organization_id'=>$org,'previous_plan'=>$current->plan,'new_plan'=>$plan,'created_at'=>now()]);
        });
    }
}
