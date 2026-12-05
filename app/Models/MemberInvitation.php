<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MemberInvitation extends Model {
    protected $fillable=['organization_id','email','role','token_hash','expires_at','accepted_at','revoked_at'];
    protected $hidden=['token_hash'];
    protected function casts(): array{return ['expires_at'=>'datetime','accepted_at'=>'datetime','revoked_at'=>'datetime'];}
}
