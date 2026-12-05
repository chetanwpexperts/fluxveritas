<?php
namespace App\Portal;
use App\Models\User;
final class Permissions {
    public const ROLES=['admin','manager','member','viewer','employee'];
    private const GRANTS=[
        'owner'=>['members.manage','analytics.read','secrets.manage','external.execute','projects.manage'],
        'admin'=>['members.manage','analytics.read','projects.manage'],
        'manager'=>['analytics.read'],
        'member'=>['analytics.read'],
        'viewer'=>['analytics.read'],
        'employee'=>[],
    ];
    public static function allows(User $user,string $permission): bool {
        return $user->is_active&&$user->organization_id&&in_array($permission,self::GRANTS[$user->role]??[],true);
    }
}
