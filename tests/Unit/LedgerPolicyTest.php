<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Governance\Domain\LedgerPolicy;
use PHPUnit\Framework\TestCase;

final class LedgerPolicyTest extends TestCase
{
    private function agent(string $status = 'active', bool $sponsor = true, array $scopes = ['claims.read']): array
    {
        return ['status' => $status, 'sponsor_active' => $sponsor, 'scopes' => $scopes];
    }

    public function test_allowed_only_when_everything_holds(): void
    {
        self::assertSame(['decision' => 'allowed', 'reason' => null], LedgerPolicy::decide($this->agent(), 'claims.read', null));
        self::assertSame(['decision' => 'allowed', 'reason' => null], LedgerPolicy::decide($this->agent(), 'claims.read', true));
    }

    public function test_denial_reasons_follow_documented_precedence(): void
    {
        self::assertSame('unknown_agent', LedgerPolicy::decide(null, 'claims.read', false)['reason']);
        self::assertSame('agent_revoked', LedgerPolicy::decide($this->agent('revoked', false, []), 'x', false)['reason']);
        self::assertSame('agent_suspended', LedgerPolicy::decide($this->agent('suspended', false, []), 'x', false)['reason']);
        self::assertSame('sponsor_inactive', LedgerPolicy::decide($this->agent('active', false, []), 'x', false)['reason']);
        self::assertSame('principal_inactive', LedgerPolicy::decide($this->agent('active', true, []), 'x', false)['reason']);
        self::assertSame('scope_not_granted', LedgerPolicy::decide($this->agent(), 'claims.write', true)['reason']);
        self::assertSame('denied', LedgerPolicy::decide($this->agent(), 'claims.write', null)['decision']);
    }

    public function test_labels(): void
    {
        self::assertTrue(LedgerPolicy::isValidLabel('mcp.tool_call'));
        foreach (['', 'Claims', '1x', 'a b', str_repeat('a', 65)] as $bad) {
            self::assertFalse(LedgerPolicy::isValidLabel($bad), $bad);
        }
    }

    private function chain(int $n): array
    {
        $entries = [];
        $previous = LedgerPolicy::GENESIS_HASH;
        for ($i = 1; $i <= $n; $i++) {
            $entry = [
                'organization_id' => 1, 'sequence' => $i, 'agent_identity' => str_repeat('a', 64), 'scope' => 'claims.read',
                'action' => 'claims.view', 'subject_type' => null, 'subject_id' => null, 'on_behalf_of_user_id' => null,
                'decision' => 'allowed', 'reason' => null, 'recorded_at' => '2026-12-08T09:00:00Z', 'previous_hash' => $previous,
            ];
            $entry['entry_hash'] = LedgerPolicy::entryHash($entry);
            $previous = $entry['entry_hash'];
            $entries[] = $entry;
        }
        return $entries;
    }

    public function test_intact_and_empty_chains_verify(): void
    {
        self::assertSame(['valid' => true, 'entries' => 3, 'first_invalid_sequence' => null], LedgerPolicy::verify($this->chain(3)));
        self::assertSame(['valid' => true, 'entries' => 0, 'first_invalid_sequence' => null], LedgerPolicy::verify([]));
    }

    public function test_edited_entry_is_detected(): void
    {
        $chain = $this->chain(3);
        $chain[1]['decision'] = 'denied';
        self::assertSame(2, LedgerPolicy::verify($chain)['first_invalid_sequence']);
    }

    public function test_removed_or_reordered_entries_are_detected(): void
    {
        $chain = $this->chain(3);
        self::assertSame(2, LedgerPolicy::verify([$chain[0], $chain[2]])['first_invalid_sequence']);
        self::assertSame(1, LedgerPolicy::verify([$chain[1], $chain[0], $chain[2]])['first_invalid_sequence']);
        self::assertSame(1, LedgerPolicy::verify(array_slice($chain, 1))['first_invalid_sequence']);
    }

    public function test_rehashed_edit_still_breaks_the_next_link(): void
    {
        $chain = $this->chain(3);
        $chain[1]['decision'] = 'denied';
        $chain[1]['entry_hash'] = LedgerPolicy::entryHash($chain[1]);
        self::assertSame(3, LedgerPolicy::verify($chain)['first_invalid_sequence']);
    }
}
