<?php
declare(strict_types=1);

namespace App\Modules\Events\Contracts;

/** V1 minimal event envelope. No arbitrary payload, user text or credentials. */
final readonly class BusinessEvent
{
    public const VERSION = 1;
    public const RULE_ALERT_CREATED = 'rule.alert.created';

    public function __construct(
        public int $organizationId,
        public string $type,
        public int $subjectId,
        public \DateTimeImmutable $occurredAt,
    ) {
        if ($organizationId <= 0 || $subjectId <= 0 || $type !== self::RULE_ALERT_CREATED) {
            throw new \InvalidArgumentException('Invalid or unsupported business event');
        }
    }
}
