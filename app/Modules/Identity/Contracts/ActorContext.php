<?php
declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/** Trusted in-process identity metadata, not a credential or authorization proof. */
final readonly class ActorContext
{
    public const VERSION = 1;

    public function __construct(public int $organizationId, public int $actorId)
    {
        if ($organizationId <= 0 || $actorId <= 0) {
            throw new \InvalidArgumentException('Actor and organization must be positive identifiers');
        }
    }
}
