<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SyncRun extends Model {
    protected $fillable=['tool_connection_id','status','event_count','started_at','finished_at','error_code'];
    protected function casts(): array { return ['started_at'=>'datetime','finished_at'=>'datetime']; }
}
