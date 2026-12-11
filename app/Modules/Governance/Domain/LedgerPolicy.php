<?php
declare(strict_types=1);

namespace App\Modules\Governance\Domain;

/** Pure rules for the agent action ledger: authorization decision and hash chaining. */
final class LedgerPolicy
{
    public const VERSION = 1;

    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Denial reasons, most fundamental first; only the first that applies is recorded. */
    public const DENIAL_REASONS = [
        'unknown_agent',
        'agent_revoked',
        'agent_suspended',
        'sponsor_inactive',
        'principal_inactive',
        'scope_not_granted',
    ];

    /**
     * @param array{status:string, sponsor_active:bool, scopes:list<string>}|null $agent
     * @param bool|null $principalActive null when the action is not on behalf of a person
     * @return array{decision:string, reason:?string}
     */
    public static function decide(?array $agent, string $scope, ?bool $principalActive): array
    {
        $reason = match (true) {
            $agent === null => 'unknown_agent',
            $agent['status'] === 'revoked' => 'agent_revoked',
            $agent['status'] !== 'active' => 'agent_suspended',
            !$agent['sponsor_active'] => 'sponsor_inactive',
            $principalActive === false => 'principal_inactive',
            !in_array($scope, $agent['scopes'], true) => 'scope_not_granted',
            default => null,
        };
        return ['decision' => $reason === null ? 'allowed' : 'denied', 'reason' => $reason];
    }

    public static function isValidLabel(string $value): bool
    {
        return preg_match('/\A[a-z][a-z0-9_.-]{0,63}\z/', $value) === 1;
    }

    /** Fields that are hashed, in a fixed order. */
    public const HASHED_FIELDS = [
        'organization_id', 'sequence', 'agent_identity', 'scope', 'action', 'subject_type', 'subject_id',
        'on_behalf_of_user_id', 'decision', 'reason', 'recorded_at', 'previous_hash',
    ];

    public static function entryHash(array $entry): string
    {
        $values = [self::VERSION];
        foreach (self::HASHED_FIELDS as $field) {
            if (!array_key_exists($field, $entry)) {
                throw new \InvalidArgumentException('Ledger entry is missing '.$field);
            }
            $values[] = $entry[$field];
        }
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Checks an organization's entries, ordered by sequence: contiguous from 1, each
     * linked to the previous entry's hash, each hash matching its recomputed content.
     *
     * @param iterable<array> $entries
     * @return array{valid:bool, entries:int, first_invalid_sequence:?int}
     */
    public static function verify(iterable $entries): array
    {
        $expectedSequence = 1;
        $previous = self::GENESIS_HASH;
        $count = 0;
        foreach ($entries as $entry) {
            $count++;
            $sequence = (int) $entry['sequence'];
            if ($sequence !== $expectedSequence || !hash_equals($previous, (string) $entry['previous_hash'])
                || !hash_equals(self::entryHash($entry), (string) $entry['entry_hash'])) {
                return ['valid' => false, 'entries' => $count, 'first_invalid_sequence' => $expectedSequence];
            }
            $previous = (string) $entry['entry_hash'];
            $expectedSequence++;
        }
        return ['valid' => true, 'entries' => $count, 'first_invalid_sequence' => null];
    }
}
