<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class McpConnection extends Model {
    protected $fillable=['organization_id','endpoint','credential','tools','discovered_at'];
    protected $hidden=['credential'];
    protected function casts(): array{return ['credential'=>'encrypted','tools'=>'array','discovered_at'=>'datetime'];}
}
