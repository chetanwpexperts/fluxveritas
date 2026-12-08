<?php
declare(strict_types=1);

namespace App\Modules\Evidence\Application;

use App\Modules\Evidence\Contracts\ObservationProvenance;

final class DescribeEvidence implements ObservationProvenance
{
    public function describe(int $organizationId, string $source, array $identity, string $label, string $detail, \DateTimeImmutable $observedAt): array
    {
        if ($organizationId < 1) {
            throw new \InvalidArgumentException('Invalid organization');
        }
        $identity = $this->identity($source, $identity);
        $key = ['version'=>1,'organization_id'=>$organizationId,'source'=>$source,'identity'=>$identity];
        $content = ['label'=>$label,'detail'=>$detail];
        return [
            'schema_version'=>1,
            'evidence_id'=>$this->digest($key),
            'content_sha256'=>$this->digest(['key'=>$key,'content'=>$content]),
            'source'=>$source,
            'source_identity'=>$identity,
            'observed_at'=>$observedAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'classification'=>$source === 'event_feed' ? 'recorded_aggregate' : 'recorded_observation',
            'verification'=>'not_independently_verified',
        ];
    }

    private function identity(string $source, array $identity): array
    {
        if (in_array($source,['tasks','sync_runs','tool_connections','workflow_runs'],true)) {
            if (array_keys($identity)!==['record_id'] || !is_int($identity['record_id']) || $identity['record_id']<1) {
                throw new \InvalidArgumentException('Invalid record identity');
            }
            return $identity;
        }
        if ($source !== 'event_feed' || array_keys($identity)!==['start','end']) {
            throw new \InvalidArgumentException('Unsupported evidence source');
        }
        foreach (['start','end'] as $field) {
            if (!is_string($identity[$field]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$identity[$field])) {
                throw new \InvalidArgumentException('Invalid UTC window');
            }
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$identity[$field],new \DateTimeZone('UTC'));
            if (!$date || $date->format('Y-m-d')!==$identity[$field]) {
                throw new \InvalidArgumentException('Invalid UTC date');
            }
        }
        $start=new \DateTimeImmutable($identity['start'],new \DateTimeZone('UTC'));
        $end=new \DateTimeImmutable($identity['end'],new \DateTimeZone('UTC'));
        if ($start->modify('+7 days')!=$end) {
            throw new \InvalidArgumentException('Expected seven-day half-open window');
        }
        return $identity;
    }

    private function digest(array $value): string
    {
        return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
}
