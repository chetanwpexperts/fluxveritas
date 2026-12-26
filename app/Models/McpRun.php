<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class McpRun extends Model {
    protected $fillable=['mcp_connection_id','tool','arguments','configuration_digest','status','requested_by','approved_by','approved_at','finished_at','result','ledger_sequence','risk','auto_approved'];
    protected $hidden=['arguments','configuration_digest','result'];
    protected function casts(): array{return ['arguments'=>'encrypted','result'=>'encrypted','approved_at'=>'datetime','finished_at'=>'datetime','auto_approved'=>'boolean'];}
}
