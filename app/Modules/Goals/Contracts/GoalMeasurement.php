<?php
declare(strict_types=1);

namespace App\Modules\Goals\Contracts;

final readonly class GoalMeasurement
{
    public const VERSION = 1;

    public function __construct(public ?int $observedValue, public string $coverage, public \DateTimeImmutable $capturedAt)
    {
        if (!in_array($coverage, ['no_source','partial_source','observed_records'], true)
            || ($observedValue === null) !== ($coverage === 'no_source')
            || ($observedValue !== null && $observedValue < 0)) {
            throw new \InvalidArgumentException('Invalid measurement or coverage');
        }
    }

    public function toArray(): array
    {
        return ['schema_version'=>self::VERSION, 'observed_value'=>$this->observedValue,
            'coverage'=>$this->coverage, 'captured_at'=>$this->capturedAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z')];
    }
}
