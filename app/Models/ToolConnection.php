<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ToolConnection extends Model {
    protected $fillable=['organization_id','driver','resource','credential','last_synced_at','auto_sync','next_sync_at','settings'];
    protected $hidden=['credential','settings'];
    protected function casts(): array { return ['credential'=>'encrypted','last_synced_at'=>'datetime','auto_sync'=>'boolean','next_sync_at'=>'datetime','settings'=>'encrypted:array']; }
}
