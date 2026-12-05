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
        foreach(self::INDEXES as $table=>$indexes){Schema::table($table,function(Blueprint $t)use($indexes){foreach($indexes as $name=>$columns){$t->dropIndex($name);}});}
    }
};
