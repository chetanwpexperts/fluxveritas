<?php
declare(strict_types=1);

namespace App\Modules\Evidence\Infrastructure;

use App\Modules\Evidence\Contracts\EvidenceProvenance;
use App\Modules\Evidence\Domain\ProvenanceIdentity;
use Illuminate\Support\Facades\DB;

final class DatabaseEvidenceProvenance implements EvidenceProvenance
{
    public function captureBusinessEvent(int $organizationId, int $eventId): ?array
    {
        $identity = ProvenanceIdentity::identity($organizationId, $eventId);
        return DB::transaction(function () use ($organizationId, $eventId, $identity) {
            $event = DB::table('business_events')->where('organization_id', $organizationId)
                ->where('id', $eventId)->lockForUpdate()->first();
            if (!$event) {
                return null;
            }
            $occurred = (new \DateTimeImmutable($event->occurred_at, new \DateTimeZone('UTC')))
                ->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
            $digest = ProvenanceIdentity::digest($organizationId, $eventId, $event->event_type,
                (int) $event->subject_id, (int) $event->schema_version, $occurred);
            DB::table('evidence_provenance')->insertOrIgnore([
                'organization_id'=>$organizationId, 'identity'=>$identity, 'source_kind'=>'business_event',
                'source_id'=>$eventId, 'source_type'=>$event->event_type, 'subject_id'=>$event->subject_id,
                'source_version'=>$event->schema_version, 'source_occurred_at'=>$occurred,
                'digest'=>$digest, 'identity_version'=>ProvenanceIdentity::VERSION,
                'captured_at'=>now()->utc()->format('Y-m-d\TH:i:s\Z'),
            ]);
            $stored = $this->find($organizationId, $identity);
            if (!$stored || !hash_equals($stored['digest'], $digest)) {
                throw new \LogicException('Conflicting evidence snapshot or persistence failure');
            }
            return $stored;
        });
    }

    public function find(int $organizationId, string $identity): ?array
    {
        if ($organizationId < 1 || !preg_match('/\A[a-f0-9]{64}\z/', $identity)) {
            throw new \InvalidArgumentException('Invalid evidence lookup');
        }
        $row = DB::table('evidence_provenance')->where('organization_id', $organizationId)
            ->where('identity', $identity)->first();
        if (!$row) {
            return null;
        }
        $digest = ProvenanceIdentity::digest($organizationId, (int) $row->source_id, $row->source_type,
            (int) $row->subject_id, (int) $row->source_version, $row->source_occurred_at);
        if ($row->source_kind !== 'business_event' || (int) $row->identity_version !== ProvenanceIdentity::VERSION
            || !hash_equals(ProvenanceIdentity::identity($organizationId, (int) $row->source_id), $identity)
            || !hash_equals($digest, $row->digest)) {
            throw new \LogicException('Evidence snapshot integrity mismatch');
        }
        return [
            'identity'=>$identity, 'identity_version'=>(int) $row->identity_version,
            'source_kind'=>$row->source_kind, 'source_id'=>(int) $row->source_id,
            'source_type'=>$row->source_type, 'subject_id'=>(int) $row->subject_id,
            'source_version'=>(int) $row->source_version, 'source_occurred_at'=>$row->source_occurred_at,
            'captured_at'=>$row->captured_at, 'digest'=>$row->digest,
        ];
    }
}
