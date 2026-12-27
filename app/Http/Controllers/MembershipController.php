<?php
namespace App\Http\Controllers;
use App\Models\MemberInvitation;
use App\Models\Organization;
use App\Models\User;
use App\Portal\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
final class MembershipController extends Controller {
    private function org(Request $request): int{
        app(\App\Portal\AuditedPermission::class)->enforce($request->user(),'members.manage');
        return (int)$request->user()->organization_id;
    }
    private function audit(int $org,?int $actor,string $action,int $subject,array $details=[]): void{
        DB::table('membership_audits')->insert(['organization_id'=>$org,'actor_id'=>$actor,'action'=>$action,'subject_id'=>$subject,'details'=>json_encode($details,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
    }
    private function canManageRole(User $actor,string $role): bool{
        return in_array($role,Permissions::ROLES,true)&&($actor->role==='owner'||$role!=='admin');
    }
    public function index(Request $request){
        $org=$this->org($request);
        $members=User::where('organization_id',$org)->orderBy('id')->simplePaginate(25,['*'],'members_page')->withQueryString();
        $invitations=MemberInvitation::where('organization_id',$org)->orderByDesc('id')->simplePaginate(25,['*'],'invitations_page')->withQueryString();
        $audits=DB::table('membership_audits')->where('organization_id',$org)->orderByDesc('id')->simplePaginate(25,['*'],'audits_page')->withQueryString();
        $roles=array_values(array_filter(Permissions::ROLES,fn($role)=>$this->canManageRole($request->user(),$role)));
        return view('portal.members',compact('members','invitations','audits','roles'));
    }
    public function invite(Request $request){
        $org=$this->org($request);
        $data=$request->validate(['email'=>['required','email','max:255',\App\Portal\EmailPolicy::rule()],'role'=>['required','in:'.implode(',',Permissions::ROLES)]]);
        abort_unless($this->canManageRole($request->user(),$data['role']),403);
        $email=strtolower($data['email']);$token=bin2hex(random_bytes(32));
        DB::transaction(function()use($org,$request,$data,$email,$token){
            $organization=Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            abort_if(User::whereRaw('LOWER(email) = ?',[$email])->exists(),422,'Email unavailable.');
            MemberInvitation::where('organization_id',$org)->where('email',$email)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at'=>now()]);
            $reserved=MemberInvitation::where('organization_id',$org)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at','>',now())->count();
            abort_if(User::where('organization_id',$org)->count()+$reserved >= min((int)$organization->max_employees,\App\Portal\PlanCatalog::cap('members',$org)),422,'Member limit reached.');
            $invite=MemberInvitation::create(['organization_id'=>$org,'email'=>$email,'role'=>$data['role'],'token_hash'=>hash('sha256',$token),'expires_at'=>now()->addHours(48)]);
            $this->audit($org,$request->user()->id,'invitation.created',$invite->id,['role'=>$data['role']]);
        });
        return response()->view('portal.invite-token',compact('token'))->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }
    public function acceptForm(){return response()->view('portal.invite-accept')->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');}
    public function accept(Request $request){
        $data=$request->validate(['token'=>['required','regex:/\\A[a-f0-9]{64}\\z/'],'name'=>['required','string','max:150'],'password'=>['required','confirmed','max:72',Password::min(12)]]);
        $hash=hash('sha256',$data['token']);
        $initial=MemberInvitation::where('token_hash',$hash)->first();
        abort_unless($initial,422,'Invitation invalid or expired.');
        $user=DB::transaction(function()use($initial,$hash,$data){
            $org=Organization::whereKey($initial->organization_id)->lockForUpdate()->firstOrFail();
            $invite=MemberInvitation::where('token_hash',$hash)->lockForUpdate()->firstOrFail();
            abort_if($invite->accepted_at||$invite->revoked_at||$invite->expires_at->lte(now())||!in_array($invite->role,Permissions::ROLES,true),422,'Invitation invalid or expired.');
            abort_if(User::whereRaw('LOWER(email) = ?',[$invite->email])->exists()||User::where('organization_id',$org->id)->count()>=min((int)$org->max_employees,\App\Portal\PlanCatalog::cap('members',(int)$org->id)),422,'Invitation unavailable.');
            $user=new User(['name'=>$data['name'],'email'=>$invite->email,'password'=>$data['password']]);
            $user->organization_id=$org->id;$user->role=$invite->role;$user->is_active=true;$user->save();
            $invite->update(['accepted_at'=>now()]);
            $this->audit($org->id,$user->id,'invitation.accepted',$invite->id,['role'=>$user->role]);
            return $user;
        });
        Auth::login($user);$request->session()->regenerate();
        return redirect()->route('dashboard');
    }
    public function revoke(Request $request,int $id){
        $org=$this->org($request);
        DB::transaction(function()use($request,$org,$id){
            Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            $invite=MemberInvitation::where('organization_id',$org)->lockForUpdate()->findOrFail($id);
            abort_unless($this->canManageRole($request->user(),$invite->role),403);
            if(!$invite->accepted_at&&!$invite->revoked_at){$invite->update(['revoked_at'=>now()]);$this->audit($org,$request->user()->id,'invitation.revoked',$id);}
        });
        return back()->with('status','Invitation revoked if pending.');
    }
    public function update(Request $request,int $id){
        $org=$this->org($request);
        $data=$request->validate(['role'=>['required','in:'.implode(',',Permissions::ROLES)],'active'=>['required','boolean']]);
        DB::transaction(function()use($request,$org,$id,$data){
            Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            $member=User::where('organization_id',$org)->lockForUpdate()->findOrFail($id);
            abort_unless($member->id!==$request->user()->id&&$this->canManageRole($request->user(),$member->role)&&$this->canManageRole($request->user(),$data['role']),403);
            $old=['role'=>$member->role,'active'=>(bool)$member->is_active];
            $member->role=$data['role'];$member->is_active=(bool)$data['active'];$member->save();
            $this->audit($org,$request->user()->id,'member.updated',$id,['old'=>$old,'new'=>['role'=>$member->role,'active'=>(bool)$member->is_active]]);
        });
        return back()->with('status','Member updated.');
    }
}
