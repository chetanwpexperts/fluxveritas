<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class BusinessAlert extends Model {
    protected $fillable=['business_rule_id','observed_count','window_start','window_end','acknowledged_at'];
    protected function casts(): array {return ['window_start'=>'datetime','window_end'=>'datetime','acknowledged_at'=>'datetime'];}
}
