<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class BusinessGoalObservation extends Model {
    public $timestamps=false;
    protected $fillable=['business_goal_id','recorded_by','observed_value','assessment','coverage','captured_at'];
    protected function casts(): array {return ['observed_value'=>'integer','captured_at'=>'datetime'];}
}
