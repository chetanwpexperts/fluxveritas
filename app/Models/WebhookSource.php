<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WebhookSource extends Model {
    protected $fillable=['organization_id','public_id','name','secret','mapping','provider'];
    protected $hidden=['secret'];
    protected function casts(): array { return ['secret'=>'encrypted','mapping'=>'array']; }
}
