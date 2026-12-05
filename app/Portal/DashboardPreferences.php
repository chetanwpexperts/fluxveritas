<?php
namespace App\Portal;
use App\Models\User;
use Illuminate\Http\Request;
final class DashboardPreferences {
    public function available(User $user): array {
        $sections=['projects'=>'Project metrics','attention'=>'Attention lists','modules'=>'Workspace shortcuts'];
        if(Permissions::allows($user,'analytics.read')){$sections['activity']='Activity chart';}
        if($user->role==='owner'){$sections['operations']='Integration and automation metrics';}
        return $sections;
    }
    private function key(User $user): string {return 'dashboard_preferences.'.$user->organization_id.'.'.$user->id;}
    public function get(Request $request): array {
        $available=array_keys($this->available($request->user()));
        $saved=$request->session()->get($this->key($request->user()),[]);
        return ['sections'=>array_values(array_intersect($available,$saved['sections']??$available)),
            'days'=>in_array($saved['days']??7,[7,30,90],true)?($saved['days']??7):7];
    }
    public function save(Request $request,array $sections,int $days): void {
        $request->session()->put($this->key($request->user()),['sections'=>array_values(array_intersect(array_keys($this->available($request->user())),$sections)),'days'=>$days]);
    }
    public function reset(Request $request): void {$request->session()->forget($this->key($request->user()));}
}
