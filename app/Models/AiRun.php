<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AiRun extends Model {
    protected $fillable=['organization_id','provider','model','purpose','status','days','input_tokens','output_tokens','result'];
    protected $hidden=['result'];
    protected function casts(): array { return ['result'=>'encrypted']; }
}
