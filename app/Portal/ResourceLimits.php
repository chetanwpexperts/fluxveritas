<?php
namespace App\Portal;
use Illuminate\Support\Facades\DB;
final class ResourceLimits {
    public static function limit(string $key,?int $org=null): int {
        $global=max(1,(int)config('portal_resources.'.$key));
        return $org===null?$global:min($global,PlanCatalog::cap($key,$org));
    }
    // All quota writers acquire the organization lock before a connection/source lock.
    public static function lock(int $org): void {
        abort_unless(DB::table('organizations')->where('id',$org)->lockForUpdate()->first(),404);
    }
    public static function connection(string $table,string $key,array $identity): void {
        if(DB::table($table)->where($identity)->exists()){return;}
        abort_if(DB::table($table)->where('organization_id',$identity['organization_id'])->count()>=self::limit($key,(int)$identity['organization_id']),429,'Workspace connection limit reached.');
    }
    public static function events(int $org): int {
        return DB::table('integration_events')->whereIn('tool_connection_id',DB::table('tool_connections')->where('organization_id',$org)->select('id'))->count()
            +DB::table('webhook_events')->whereIn('webhook_source_id',DB::table('webhook_sources')->where('organization_id',$org)->select('id'))->count();
    }
}
