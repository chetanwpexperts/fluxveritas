<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Identity\Domain\AgentPolicy;
use PHPUnit\Framework\TestCase;

final class AgentPolicyTest extends TestCase
{
    public function test_identity_is_stable_and_tenant_scoped(): void
    {
        self::assertSame(AgentPolicy::identity(1, 'sales-bot'), AgentPolicy::identity(1, 'sales-bot'));
        self::assertNotSame(AgentPolicy::identity(1, 'sales-bot'), AgentPolicy::identity(2, 'sales-bot'));
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', AgentPolicy::identity(1, 'sales-bot'));
    }

    public function test_invalid_keys_are_rejected(): void
    {
        foreach (['', 'A', 'Bot', '1bot', 'bot key', str_repeat('a', 65)] as $key) {
            self::assertFalse(AgentPolicy::isValidKey($key), $key);
        }
        $this->expectException(\InvalidArgumentException::class);
        AgentPolicy::identity(0, 'bot');
    }

    public function test_scopes_are_normalized_from_a_closed_vocabulary(): void
    {
        self::assertSame(['claims.read', 'evidence.read'], AgentPolicy::normalizeScopes(['evidence.read', 'claims.read', 'evidence.read']));
        foreach ([[], ['admin.everything'], [42]] as $bad) {
            try {
                AgentPolicy::normalizeScopes($bad);
                self::fail('Expected rejection');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_lifecycle_transitions(): void
    {
        self::assertSame('suspended', AgentPolicy::transition('active', 'suspend'));
        self::assertNull(AgentPolicy::transition('suspended', 'suspend'));
        self::assertSame('active', AgentPolicy::transition('suspended', 'reinstate'));
        self::assertNull(AgentPolicy::transition('active', 'reinstate'));
        self::assertSame('revoked', AgentPolicy::transition('active', 'revoke'));
        self::assertSame('revoked', AgentPolicy::transition('suspended', 'revoke'));
        foreach (['suspend', 'reinstate', 'revoke'] as $event) {
            self::assertNull(AgentPolicy::transition('revoked', $event));
        }
        $this->expectException(\InvalidArgumentException::class);
        AgentPolicy::transition('active', 'resurrect');
    }

    public function test_permits_is_default_deny(): void
    {
        self::assertTrue(AgentPolicy::permits('active', true, ['claims.read'], 'claims.read'));
        self::assertFalse(AgentPolicy::permits('active', true, ['claims.read'], 'claims.write'));
        self::assertFalse(AgentPolicy::permits('active', false, ['claims.read'], 'claims.read'));
        self::assertFalse(AgentPolicy::permits('suspended', true, ['claims.read'], 'claims.read'));
        self::assertFalse(AgentPolicy::permits('revoked', true, ['claims.read'], 'claims.read'));
    }

    public function test_reason_rules(): void
    {
        self::assertSame('Rotating keys', AgentPolicy::normalizeReason('  Rotating keys ', true));
        self::assertNull(AgentPolicy::normalizeReason('  ', false));
        self::assertFalse(AgentPolicy::canChangeScopes('revoked'));
        self::assertTrue(AgentPolicy::canChangeScopes('suspended'));
        $this->expectException(\InvalidArgumentException::class);
        AgentPolicy::normalizeReason(' ', true);
    }
}
