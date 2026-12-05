<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    private const INDEXES=[
        'sync_runs'=>['sync_connection_latest_idx'=>['tool_connection_id','id'],'sync_running_recovery_idx'=>['status','started_at'],'sync_queued_recovery_idx'=>['status','created_at'],'sync_failure_period_idx'=>['tool_connection_id','status','finished_at']],
        'project_members'=>['project_member_lookup_idx'=>['user_id','project_id']],
        'projects'=>['project_org_list_idx'=>['organization_id','id']],
        'tasks'=>['task_project_list_idx'=>['project_id','id']],
        'webhook_sources'=>['webhook_org_list_idx'=>['organization_id','id']],
    ];
    public function up(): void {
        foreach(self::INDEXES as $table=>$indexes){Schema::table($table,function(Blueprint $t)use($indexes){foreach($indexes as $name=>$columns){$t->index($columns,$name);}});}
    }
    public function down(): void {
        // InnoDB may replace implicit FK indexes when a covering index is added.
        // Ensure a surviving leading-column index before dropping our indexes.
        if(in_array(Schema::getConnection()->getDriverName(),['mysql','mariadb'],true)){
            foreach(['project_members'=>'user_id','projects'=>'organization_id','tasks'=>'project_id','webhook_sources'=>'organization_id','sync_runs'=>'tool_connection_id'] as $table=>$column){
                $removed=array_keys(self::INDEXES[$table]);
                $survives=collect(Schema::getIndexes($table))->contains(fn($index)=>!in_array($index['name'],$removed,true)&&($index['columns'][0]??null)===$column);
                if(!$survives){
                    Schema::table($table,fn(Blueprint $t)=>$t->index($column,$table.'_fk_support_idx'));
                }
            }
        }
        foreach(self::INDEXES as $table=>$indexes){Schema::table($table,function(Blueprint $t)use($indexes){foreach($indexes as $name=>$columns){$t->dropIndex($name);}});}
    }
};
