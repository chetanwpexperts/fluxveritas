<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Workflow extends Model {
    protected $fillable=['business_rule_id','name','action','requires_approval','enabled'];
    protected function casts(): array {return ['requires_approval'=>'boolean','enabled'=>'boolean'];}
}
