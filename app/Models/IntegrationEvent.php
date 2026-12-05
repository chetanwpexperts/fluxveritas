<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class IntegrationEvent extends Model {
    protected $fillable=['tool_connection_id','external_id','kind','occurred_at','metadata'];
    protected function casts(): array { return ['metadata'=>'array','occurred_at'=>'datetime']; }
}
