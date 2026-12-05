<?php
namespace App\Portal;

/** Unsupervised one-dimensional robust location/scale estimator. */
final class RobustAnomalyModel {
    public const MIN_SAMPLES=14;
    public const MAX_SAMPLES=60;
    public const THRESHOLD=3.5;
    private function median(array $values): float {
        sort($values,SORT_NUMERIC);
        $n=count($values);$mid=intdiv($n,2);
        return $n%2?(float)$values[$mid]:($values[$mid-1]+$values[$mid])/2;
    }
    public function fit(array $history): ?array {
        if(count($history)<self::MIN_SAMPLES||count($history)>self::MAX_SAMPLES){return null;}
        $center=$this->median($history);
        $mad=$this->median(array_map(fn($v)=>abs($v-$center),$history));
        // A one-count scale floor avoids division by zero and extreme scores for flat histories.
        return ['center'=>$center,'mad'=>$mad,'scale'=>max(1.0,1.4826*$mad),'samples'=>count($history)];
    }
    public function score(array $model,int $value,string $direction): array {
        $signed=($value-$model['center'])/$model['scale'];
        $adverse=$direction==='at_most'?$signed:-$signed;
        return ['signed_score'=>$signed,'adverse_score'=>$adverse,'flagged'=>$adverse>=self::THRESHOLD];
    }
}
