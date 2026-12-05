<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class BusinessDecisionReview extends Model {
    public $timestamps=false;
    protected $fillable=['business_decision_id','reviewed_by','outcome','notes','evidence_snapshot','captured_at','created_at'];
    protected $hidden=['evidence_snapshot'];
    protected function casts(): array {return ['evidence_snapshot'=>'encrypted:array','captured_at'=>'datetime','created_at'=>'datetime'];}
}
