<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class BusinessDecision extends Model {
    protected $fillable=['organization_id','created_by','title','rationale','intended_outcome','review_due_date','finding_key','evidence_snapshot','captured_at','status'];
    protected $hidden=['evidence_snapshot'];
    protected function casts(): array {return ['evidence_snapshot'=>'encrypted:array','captured_at'=>'datetime','review_due_date'=>'date'];}
}
