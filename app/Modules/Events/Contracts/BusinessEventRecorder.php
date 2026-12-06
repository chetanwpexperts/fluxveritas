<?php
declare(strict_types=1);

namespace App\Modules\Events\Contracts;

interface BusinessEventRecorder
{
    /** Record inside the source mutation transaction. Conflicting duplicates fail closed. */
    public function record(BusinessEvent $event): void;
}
