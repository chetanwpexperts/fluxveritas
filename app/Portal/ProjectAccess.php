<?php
namespace App\Portal;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
final class ProjectAccess {
    public function manage(User $user): bool {
        return Permissions::allows($user,'projects.manage');
    }
    public function projects(User $user): Builder {
        abort_unless($user->is_active&&$user->organization_id,403);
        $query=DB::table('projects')->where('organization_id',$user->organization_id);
        if(!$this->manage($user)){
            $query->whereIn('id',DB::table('project_members')->where('user_id',$user->id)->select('project_id'));
        }
        return $query;
    }
    public function project(User $user,int $id): object{
        $project=$this->projects($user)->where('id',$id)->first();
        abort_unless($project,404);return $project;
    }
    public function activeMember(int $org,int $userId): object{
        $member=DB::table('users')->where('organization_id',$org)->where('is_active',true)->where('id',$userId)->first();
        abort_unless($member,422,'Select an active organization member.');return $member;
    }
}
