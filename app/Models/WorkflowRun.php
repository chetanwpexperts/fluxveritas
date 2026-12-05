<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WorkflowRun extends Model {
    protected $fillable=['workflow_id','business_alert_id','status','approved_by','approved_at','finished_at','error_code'];
    protected function casts(): array {return ['approved_at'=>'datetime','finished_at'=>'datetime'];}
}
