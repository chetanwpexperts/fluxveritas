<?php
namespace App\Http\Controllers;
use App\Portal\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class ProjectWorkspaceController extends Controller {
    public function __construct(private ProjectAccess $access){}
    private function manager(Request $request): int{
        abort_unless($this->access->manage($request->user()),403);
        return (int)$request->user()->organization_id;
    }
    public function index(Request $request){
        $user=$request->user();$manage=$this->access->manage($user);
        $projects=$this->access->projects($user)->orderByDesc('id')->simplePaginate(25);
        $teams=$manage?DB::table('teams')->where('organization_id',$user->organization_id)->orderBy('name')->get():collect();
        $members=$manage?DB::table('users')->where('organization_id',$user->organization_id)->where('is_active',true)->orderBy('name')->get(['id','name']):collect();
        $teamMembers=$manage?DB::table('team_members as tm')->join('teams as t','t.id','=','tm.team_id')->join('users as u','u.id','=','tm.user_id')
            ->where('t.organization_id',$user->organization_id)->where('u.organization_id',$user->organization_id)->select('tm.team_id','u.id','u.name')->get()->groupBy('team_id'):collect();
        return view('portal.projects',compact('projects','teams','members','teamMembers','manage'));
    }
    public function team(Request $request){
        $org=$this->manager($request);
        $data=$request->validate(['name'=>['required','string','max:120'],'department'=>['nullable','string','max:120']]);
        DB::transaction(function()use($org,$data){
            DB::table('organizations')->where('id',$org)->lockForUpdate()->first();
            abort_if(DB::table('teams')->where('organization_id',$org)->count()>=100,422);
            abort_if(DB::table('teams')->where('organization_id',$org)->where('name',$data['name'])->exists(),422,'Team already exists.');
            DB::table('teams')->insert($data+['organization_id'=>$org,'created_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('status','Team created.');
    }
    public function teamMember(Request $request,int $id){
        $org=$this->manager($request);$data=$request->validate(['user_id'=>['required','integer'],'add'=>['required','boolean']]);
        abort_unless(DB::table('teams')->where('organization_id',$org)->where('id',$id)->exists(),404);
        if($data['add']){
            $this->access->activeMember($org,$data['user_id']);
            DB::table('team_members')->insertOrIgnore(['team_id'=>$id,'user_id'=>$data['user_id']]);
        }else{DB::table('team_members')->where('team_id',$id)->where('user_id',$data['user_id'])->delete();}
        return back()->with('status','Team membership updated.');
    }
    public function create(Request $request){
        $org=$this->manager($request);$data=$request->validate(['name'=>['required','string','max:150'],'description'=>['nullable','string','max:4000'],'team_id'=>['nullable','integer']]);
        if(!empty($data['team_id'])){abort_unless(DB::table('teams')->where('organization_id',$org)->where('id',$data['team_id'])->exists(),422);}
        $creator=(int)$request->user()->id;
        $id=DB::transaction(function()use($org,$data,$creator){
            DB::table('organizations')->where('id',$org)->lockForUpdate()->first();
            abort_if(DB::table('projects')->where('organization_id',$org)->count()>=200,422);
            $id=DB::table('projects')->insertGetId($data+['organization_id'=>$org,'status'=>'active','created_at'=>now(),'updated_at'=>now()]);
            // The creator joins the project so tasks can be assigned straight away.
            DB::table('project_members')->insertOrIgnore(['project_id'=>$id,'user_id'=>$creator]);
            return $id;
        });
        return redirect()->route('projects.show',$id)->with('status','Project created.');
    }
    public function show(Request $request,int $id){
        $user=$request->user();$project=$this->access->project($user,$id);$manage=$this->access->manage($user);
        $members=DB::table('project_members as pm')->join('users as u','u.id','=','pm.user_id')->where('pm.project_id',$id)
            ->where('u.organization_id',$user->organization_id)->select('u.id','u.name','u.is_active','u.role')->orderBy('u.name')->get();
        $candidates=$manage?DB::table('users')->where('organization_id',$user->organization_id)->where('is_active',true)->get(['id','name']):collect();
        $tasks=DB::table('tasks')->leftJoin('users as au',function($join)use($user){$join->on('au.id','=','tasks.assigned_to')->where('au.organization_id','=',$user->organization_id);})
            ->where('tasks.project_id',$id)->select('tasks.*','au.name as assignee_name')->orderByDesc('tasks.id')->simplePaginate(30);
        $counts=DB::table('tasks')->where('project_id',$id)->select('status')->selectRaw('count(*) as total')->groupBy('status')->pluck('total','status');
        $teams=$manage?DB::table('teams')->where('organization_id',$user->organization_id)->orderBy('name')->get():collect();
        $comments=DB::table('task_comments as c')->leftJoin('users as u','u.id','=','c.user_id')->whereIn('c.task_id',$tasks->getCollection()->pluck('id'))->select('c.*','u.name as author')->orderBy('c.id')->get()->groupBy('task_id');
        $connections=$user->role==='owner'?DB::table('tool_connections')->where('organization_id',$user->organization_id)->get(['id','driver','resource']):collect();
        $mapped=$user->role==='owner'?DB::table('project_integrations')->where('project_id',$id)->pluck('tool_connection_id')->all():[];
        return view('portal.project',compact('project','manage','members','candidates','tasks','counts','teams','comments','connections','mapped'));
    }
    public function member(Request $request,int $id){
        $org=$this->manager($request);$data=$request->validate(['user_id'=>['required','integer'],'add'=>['required','boolean']]);
        DB::transaction(function()use($request,$org,$id,$data){
            $project=$this->access->projects($request->user())->where('id',$id)->lockForUpdate()->first();abort_unless($project,404);
            abort_unless($project->status==='active',409);
            if($data['add']){
                $this->access->activeMember($org,$data['user_id']);
                DB::table('project_members')->insertOrIgnore(['project_id'=>$id,'user_id'=>$data['user_id']]);
            }else{
                abort_if(DB::table('tasks')->where('project_id',$id)->where('assigned_to',$data['user_id'])->whereIn('status',['pending','in_progress'])->exists(),409,'Resolve open tasks before removing membership.');
                DB::table('project_members')->where('project_id',$id)->where('user_id',$data['user_id'])->delete();
            }
        });
        return back()->with('status','Project membership updated.');
    }
    public function task(Request $request,int $id){
        $org=$this->manager($request);
        $data=$request->validate(['title'=>['required','string','max:200'],'description'=>['nullable','string','max:4000'],'assigned_to'=>['required','integer'],'priority'=>['sometimes','in:low,normal,high,urgent'],'due_date'=>['nullable','date_format:Y-m-d']]);
        DB::transaction(function()use($request,$org,$id,$data){
            $project=$this->access->projects($request->user())->where('id',$id)->lockForUpdate()->first();abort_unless($project,404);
            abort_unless($project->status==='active',409);
            $member=$this->access->activeMember($org,$data['assigned_to']);
            abort_if($member->role==='viewer',422,'Viewers cannot be assigned tasks.');
            abort_unless(DB::table('project_members')->where('project_id',$id)->where('user_id',$data['assigned_to'])->exists(),422,'Assignee must belong to project.');
            DB::table('tasks')->insert($data+['project_id'=>$id,'assigned_by'=>$request->user()->id,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('status','Task created.');
    }
    public function status(Request $request,int $id,int $taskId){
        $user=$request->user();
        $data=$request->validate(['status'=>['required','in:pending,in_progress,completed']]);
        DB::transaction(function()use($user,$id,$taskId,$data){
            $project=$this->access->projects($user)->where('id',$id)->lockForUpdate()->first();abort_unless($project,404);
            abort_unless($project->status==='active',409);
            $task=DB::table('tasks')->where('project_id',$id)->where('id',$taskId)->lockForUpdate()->first();abort_unless($task,404);
            abort_unless($this->access->manage($user)||($user->role!=='viewer'&&(int)$task->assigned_to===(int)$user->id),403);
            $status=$data['status'];
            DB::table('tasks')->where('id',$taskId)->update(['status'=>$status,
                'started_at'=>$status==='pending'?null:($task->started_at??now()),
                'completed_at'=>$status==='completed'?($task->completed_at??now()):null,'updated_at'=>now()]);
        });
        return back()->with('status','Task status updated.');
    }
}
