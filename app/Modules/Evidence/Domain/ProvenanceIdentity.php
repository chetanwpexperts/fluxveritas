<?php
declare(strict_types=1);

namespace App\Modules\Evidence\Domain;

final class ProvenanceIdentity
{
    public const VERSION = 1;

    public static function identity(int $organizationId, int $eventId): string
    {
        if ($organizationId < 1 || $eventId < 1) {
            throw new \InvalidArgumentException('Invalid evidence identity');
        }
        return hash('sha256', 'evidence:v1:business_event:'.$organizationId.':'.$eventId);
    }

    public static function digest(int $organizationId, int $eventId, string $type, int $subjectId, int $version, string $occurredAt): string
    {
        return hash('sha256', json_encode([
            self::VERSION, self::identity($organizationId, $eventId), $type, $subjectId, $version, $occurredAt,
        ], JSON_THROW_ON_ERROR));
    }
}
