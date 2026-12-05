<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class BusinessRule extends Model {
    protected $fillable=['organization_id','name','condition','source_type','event_kind','window_hours','threshold','enabled','next_evaluation_at','last_evaluated_at','last_matched'];
    protected function casts(): array {return ['enabled'=>'boolean','last_matched'=>'boolean','next_evaluation_at'=>'datetime','last_evaluated_at'=>'datetime','window_hours'=>'integer','threshold'=>'integer'];}
}
