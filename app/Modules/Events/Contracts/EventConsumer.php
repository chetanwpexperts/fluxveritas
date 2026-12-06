<?php
declare(strict_types=1);

namespace App\Modules\Events\Contracts;

/** Local transactional consumers only: no network, external effects or independent commits. */
interface EventConsumer
{
    public function handle(int $eventId, BusinessEvent $event): void;
}
