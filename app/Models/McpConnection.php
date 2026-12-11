<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class McpConnection extends Model {
    protected $fillable=['organization_id','endpoint','credential','tools','discovered_at','allowed_tools','agent_identity'];
    protected $hidden=['credential'];
    protected function casts(): array{return ['credential'=>'encrypted','tools'=>'array','allowed_tools'=>'array','discovered_at'=>'datetime'];}
}
