<?php
declare(strict_types=1);

namespace App\Modules\Goals\Infrastructure;

use App\Modules\Goals\Contracts\GoalMeasurement;
use App\Modules\Goals\Contracts\GoalMeasurementReader;
use App\Modules\Identity\Contracts\ActorContext;
use App\Models\User;

/** Rechecks stored identity at the read boundary. No client-supplied roles. */
final class AuthorizedGoalReader
{
    public function __construct(private readonly GoalMeasurementReader $reader) {}

    public function measure(ActorContext $actor, string $metric, \DateTimeImmutable $now): GoalMeasurement
    {
        $user = User::query()->whereKey($actor->actorId)
            ->where('organization_id', $actor->organizationId)
            ->where('is_active', true)->where('role', 'owner')->first();
        abort_unless($user, 403);
        $result = $this->reader->measure($actor->organizationId, $metric, $now);
        return new GoalMeasurement($result['observed_value'], $result['coverage'], $now);
    }
}
