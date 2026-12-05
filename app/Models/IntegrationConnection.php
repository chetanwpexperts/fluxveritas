<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationConnection extends Model
{
    protected $fillable = ['organization_id', 'provider', 'model', 'credential', 'enabled'];
    protected $hidden = ['credential'];
    protected function casts(): array
    {
        return ['credential' => 'encrypted', 'enabled' => 'boolean'];
    }
}
