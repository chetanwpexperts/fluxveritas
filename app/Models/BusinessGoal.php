<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class BusinessGoal extends Model {
    protected $fillable=['organization_id','created_by','title','metric','direction','target','due_date','status'];
    protected function casts(): array {return ['target'=>'integer','due_date'=>'date'];}
}
