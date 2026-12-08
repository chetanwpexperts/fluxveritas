<?php
declare(strict_types=1);

namespace App\Modules\Claims\Domain;

final class ClaimIdentity
{
    public const VERSION = 1;

    /** Stable identity for one claim about one subject, distinguished by a caller-chosen key. */
    public static function identity(int $organizationId, string $subjectType, int $subjectId, string $claimKey): string
    {
        if ($organizationId < 1 || $subjectId < 1 || $subjectType === '' || $claimKey === '') {
            throw new \InvalidArgumentException('Invalid claim identity');
        }
        if (!preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $subjectType) || !preg_match('/\A[a-z][a-z0-9_]{0,127}\z/', $claimKey)) {
            throw new \InvalidArgumentException('Invalid claim identity label');
        }
        return hash('sha256', 'claim:v1:'.$organizationId.':'.$subjectType.':'.$subjectId.':'.$claimKey);
    }

    public static function digest(string $identity, int $version, string $statement): string
    {
        return hash('sha256', json_encode([self::VERSION, $identity, $version, $statement], JSON_THROW_ON_ERROR));
    }
}
