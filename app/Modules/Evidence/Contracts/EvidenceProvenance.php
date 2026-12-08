<?php
declare(strict_types=1);

namespace App\Modules\Evidence\Contracts;

/** Internal service: callers must authorize the organization before invocation. */
interface EvidenceProvenance
{
    /** Capture a retained business event; null means absent in this organization. */
    public function captureBusinessEvent(int $organizationId, int $eventId): ?array;

    /** Retrieve a snapshot only within the authorized organization. */
    public function find(int $organizationId, string $identity): ?array;
}
