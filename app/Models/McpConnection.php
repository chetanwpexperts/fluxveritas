<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class McpConnection extends Model {
    protected $fillable=['organization_id','endpoint','credential','tools','discovered_at','allowed_tools','agent_identity','tool_risks','auto_run_low'];
    protected $hidden=['credential'];
    protected function casts(): array{return ['credential'=>'encrypted','tools'=>'array','allowed_tools'=>'array','discovered_at'=>'datetime','tool_risks'=>'array','auto_run_low'=>'boolean'];}
}
