<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Governance\Domain\AccessAuditPolicy;
use PHPUnit\Framework\TestCase;

final class AccessAuditPolicyTest extends TestCase
{
    public function test_valid_decisions(): void
    {
        self::assertTrue(AccessAuditPolicy::isValidDecision('allowed'));
        self::assertTrue(AccessAuditPolicy::isValidDecision('denied'));
        self::assertFalse(AccessAuditPolicy::isValidDecision('maybe'));
        self::assertFalse(AccessAuditPolicy::isValidDecision(''));
    }

    public function test_valid_permissions(): void
    {
        self::assertTrue(AccessAuditPolicy::isValidPermission('members.manage'));
        self::assertTrue(AccessAuditPolicy::isValidPermission('analytics_read'));
        self::assertFalse(AccessAuditPolicy::isValidPermission(''));
        self::assertFalse(AccessAuditPolicy::isValidPermission('Members.Manage'));
        self::assertFalse(AccessAuditPolicy::isValidPermission('.manage'));
        self::assertFalse(AccessAuditPolicy::isValidPermission(str_repeat('a', 65)));
    }

    public function test_valid_reason(): void
    {
        self::assertTrue(AccessAuditPolicy::isValidReason(null));
        self::assertTrue(AccessAuditPolicy::isValidReason('short reason'));
        self::assertFalse(AccessAuditPolicy::isValidReason(str_repeat('a', 1001)));
    }

    public function test_digest_is_deterministic(): void
    {
        $args = [1, 2, 'members.manage', 'allowed', 'project', '5', 'ok', '2026-12-08 00:00:00'];
        self::assertSame(AccessAuditPolicy::digest(...$args), AccessAuditPolicy::digest(...$args));
    }

    public function test_digest_changes_with_each_field(): void
    {
        $base = AccessAuditPolicy::digest(1, 2, 'members.manage', 'allowed', 'project', '5', 'ok', '2026-12-08 00:00:00');
        self::assertNotSame($base, AccessAuditPolicy::digest(2, 2, 'members.manage', 'allowed', 'project', '5', 'ok', '2026-12-08 00:00:00'));
        self::assertNotSame($base, AccessAuditPolicy::digest(1, 3, 'members.manage', 'allowed', 'project', '5', 'ok', '2026-12-08 00:00:00'));
        self::assertNotSame($base, AccessAuditPolicy::digest(1, 2, 'analytics.read', 'allowed', 'project', '5', 'ok', '2026-12-08 00:00:00'));
        self::assertNotSame($base, AccessAuditPolicy::digest(1, 2, 'members.manage', 'denied', 'project', '5', 'ok', '2026-12-08 00:00:00'));
        self::assertNotSame($base, AccessAuditPolicy::digest(1, 2, 'members.manage', 'allowed', 'goal', '5', 'ok', '2026-12-08 00:00:00'));
        self::assertNotSame($base, AccessAuditPolicy::digest(1, 2, 'members.manage', 'allowed', 'project', '6', 'ok', '2026-12-08 00:00:00'));
        self::assertNotSame($base, AccessAuditPolicy::digest(1, 2, 'members.manage', 'allowed', 'project', '5', 'different', '2026-12-08 00:00:00'));
        self::assertNotSame($base, AccessAuditPolicy::digest(1, 2, 'members.manage', 'allowed', 'project', '5', 'ok', '2026-12-08 00:00:01'));
    }

    public function test_digest_handles_null_optional_fields(): void
    {
        $digest = AccessAuditPolicy::digest(1, null, 'members.manage', 'denied', null, null, null, '2026-12-08 00:00:00');
        self::assertSame(64, strlen($digest));
    }
}
