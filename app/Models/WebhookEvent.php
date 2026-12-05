<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WebhookEvent extends Model {
    protected $fillable=['webhook_source_id','external_id','kind','occurred_at'];
    protected function casts(): array { return ['occurred_at'=>'datetime']; }
}
