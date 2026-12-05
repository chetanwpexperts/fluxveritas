<?php
namespace App\Http\Controllers;
use App\Portal\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class ProjectLifecycleController extends Controller {
    public function __construct(private ProjectAccess $access){}
    private function lockedProject(Request $request,int $id,bool $manage=true): object{
        if($manage){abort_unless($this->access->manage($request->user()),403);}
        $project=$this->access->projects($request->user())->where('id',$id)->lockForUpdate()->first();
        abort_unless($project,404);return $project;
    }
    public function update(Request $request,int $id){
        $data=$request->validate(['name'=>['required','string','max:150'],'description'=>['nullable','string','max:4000'],'team_id'=>['nullable','integer']]);
        DB::transaction(function()use($request,$id,$data){
            $project=$this->lockedProject($request,$id);
            abort_unless($project->status==='active',409);
            if(!empty($data['team_id'])){abort_unless(DB::table('teams')->where('organization_id',$project->organization_id)->where('id',$data['team_id'])->exists(),422);}
            DB::table('projects')->where('id',$id)->update($data+['updated_at'=>now()]);
        });return back()->with('status','Project updated.');
    }
    public function archive(Request $request,int $id){
        $data=$request->validate(['archived'=>['required','boolean']]);
        DB::transaction(function()use($request,$id,$data){
            $this->lockedProject($request,$id);
            DB::table('projects')->where('id',$id)->update(['status'=>$data['archived']?'archived':'active','updated_at'=>now()]);
        });return back()->with('status','Project lifecycle updated.');
    }
    public function task(Request $request,int $id,int $taskId){
        $data=$request->validate(['title'=>['required','string','max:200'],'description'=>['nullable','string','max:4000'],'assigned_to'=>['required','integer'],'priority'=>['required','in:low,normal,high,urgent'],'due_date'=>['nullable','date_format:Y-m-d']]);
        DB::transaction(function()use($request,$id,$taskId,$data){
            $project=$this->lockedProject($request,$id);abort_unless($project->status==='active',409);
            $task=DB::table('tasks')->where('project_id',$id)->where('id',$taskId)->lockForUpdate()->first();abort_unless($task,404);
            $member=$this->access->activeMember($project->organization_id,$data['assigned_to']);
            abort_if($member->role==='viewer',422);
            abort_unless(DB::table('project_members')->where('project_id',$id)->where('user_id',$data['assigned_to'])->exists(),422);
            DB::table('tasks')->where('id',$taskId)->update($data+['updated_at'=>now()]);
        });return back()->with('status','Task updated.');
    }
    public function comment(Request $request,int $id,int $taskId){
        $data=$request->validate(['body'=>['required','string','max:2000']]);
        DB::transaction(function()use($request,$id,$taskId,$data){
            $project=$this->lockedProject($request,$id,false);abort_unless($project->status==='active',409);
            abort_if($request->user()->role==='viewer',403);
            abort_unless(DB::table('tasks')->where('project_id',$id)->where('id',$taskId)->exists(),404);
            abort_if(DB::table('task_comments')->where('task_id',$taskId)->count()>=200,422,'Comment limit reached.');
            DB::table('task_comments')->insert(['task_id'=>$taskId,'user_id'=>$request->user()->id,'body'=>$data['body'],'created_at'=>now(),'updated_at'=>now()]);
        });return back()->with('status','Comment added.');
    }
    public function integration(Request $request,int $id){
        abort_unless($request->user()->role==='owner',403);
        $data=$request->validate(['connection_id'=>['required','integer'],'add'=>['required','boolean']]);
        DB::transaction(function()use($request,$id,$data){
            $project=$this->lockedProject($request,$id);abort_unless($project->status==='active',409);
            abort_unless(DB::table('tool_connections')->where('organization_id',$project->organization_id)->where('id',$data['connection_id'])->exists(),422);
            $key=['project_id'=>$id,'tool_connection_id'=>$data['connection_id']];
            if($data['add']){DB::table('project_integrations')->insertOrIgnore($key);}
            else{DB::table('project_integrations')->where($key)->delete();}
        });return back()->with('status','Integration mapping updated.');
    }
}
