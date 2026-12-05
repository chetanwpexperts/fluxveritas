<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\Organization;
use App\Models\User;
use App\Models\ToolConnection;
use App\Models\SyncRun;
class DatabasePerformanceTest extends TestCase {
    use RefreshDatabase;
    public function test_connection_page_loads_only_latest_runs_and_excludes_other_tenants(): void {
        $org=Organization::create(['name'=>'A','slug'=>'a']);
        $other=Organization::create(['name'=>'B','slug'=>'b']);
        $u=new User(['name'=>'Owner','email'=>'owner@example.com','password'=>'secure-password-123']);
        $u->organization_id=$org->id;$u->role='owner';$u->is_active=true;$u->save();
        for($i=0;$i<27;$i++){
            $c=ToolConnection::create(['organization_id'=>$org->id,'driver'=>'github','resource'=>'example/project-'.$i,'credential'=>'secret']);
            foreach(['failed','succeeded'] as $status){SyncRun::create(['tool_connection_id'=>$c->id,'status'=>$status]);}
        }
        $foreign=ToolConnection::create(['organization_id'=>$other->id,'driver'=>'github','resource'=>'foreign/project','credential'=>'secret']);
        SyncRun::create(['tool_connection_id'=>$foreign->id,'status'=>'failed']);
        $response=$this->actingAs($u)->get('/integrations')->assertOk()->assertDontSee('foreign/project');
        $connections=$response->viewData('connections');$runs=$response->viewData('runs');
        $this->assertCount(25,$connections);$this->assertCount(25,$runs);
        foreach($runs as $run){$this->assertSame('succeeded',$run->status);}
        $this->get('/integrations?page=2')->assertOk()->assertViewHas('runs',fn($runs)=>count($runs)===2);
    }
    public function test_new_indexes_can_be_rolled_back_and_reapplied(): void {
        $migration=require database_path('migrations/2026_12_05_000016_add_query_indexes.php');
        $indexes=['sync_runs'=>['sync_connection_latest_idx','sync_running_recovery_idx','sync_queued_recovery_idx','sync_failure_period_idx'],'project_members'=>['project_member_lookup_idx'],'projects'=>['project_org_list_idx'],'tasks'=>['task_project_list_idx'],'webhook_sources'=>['webhook_org_list_idx']];
        $foreignKeys=[];
        foreach($indexes as $table=>$names){
            $foreignKeys[$table]=Schema::getForeignKeys($table);
            foreach($names as $name){$this->assertTrue(Schema::hasIndex($table,$name));}
        }
        $migration->down();
        foreach($indexes as $table=>$names){
            foreach($names as $name){$this->assertFalse(Schema::hasIndex($table,$name));}
            $this->assertEquals($foreignKeys[$table],Schema::getForeignKeys($table));
        }
        $migration->up();
        foreach($indexes as $table=>$names){
            foreach($names as $name){$this->assertTrue(Schema::hasIndex($table,$name));}
            $this->assertEquals($foreignKeys[$table],Schema::getForeignKeys($table));
        }
    }
}
