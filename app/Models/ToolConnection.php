<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ToolConnection extends Model {
    protected $fillable=['organization_id','driver','resource','credential','last_synced_at'];
    protected $hidden=['credential'];
    protected function casts(): array { return ['credential'=>'encrypted','last_synced_at'=>'datetime']; }
}
