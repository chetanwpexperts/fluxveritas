<?php
namespace App\Portal;
use App\Models\User;
use App\Modules\Simulation\Contracts\ScenarioComparison;
final class ImpactSimulator {
    public function __construct(private BusinessGoals $goals, private ScenarioComparison $comparison){}
    public function baseline(User $user,int $id): array {
        $goal=$this->goals->scope($user)->findOrFail($id);
        abort_unless($goal->status==='active',409,'Archived goals cannot be simulated.');
        $measurement=$this->goals->measure($user,$goal->metric);
        return ['goal'=>$goal,'measurement'=>$measurement,'metric'=>BusinessGoals::METRICS[$goal->metric]];
    }
    public function compare(User $user,int $id,array $scenarios): array {
        $base=$this->baseline($user,$id);
        $goal=$base['goal'];$value=$base['measurement']['observed_value'];
        return $base+['results'=>$this->comparison->compare($value,$goal->direction,$goal->target,$scenarios)];
    }
}
