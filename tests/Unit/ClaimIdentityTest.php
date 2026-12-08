<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Claims\Domain\ClaimIdentity;
use PHPUnit\Framework\TestCase;

final class ClaimIdentityTest extends TestCase
{
    public function test_identity_is_stable_and_scoped_by_org_subject_and_key(): void
    {
        $a = ClaimIdentity::identity(1, 'project', 5, 'delivery_risk');
        $b = ClaimIdentity::identity(1, 'project', 5, 'delivery_risk');
        self::assertSame($a, $b);
        self::assertNotSame($a, ClaimIdentity::identity(2, 'project', 5, 'delivery_risk'));
        self::assertNotSame($a, ClaimIdentity::identity(1, 'project', 6, 'delivery_risk'));
        self::assertNotSame($a, ClaimIdentity::identity(1, 'project', 5, 'quality_risk'));
    }

    public function test_digest_changes_with_version_or_statement(): void
    {
        $identity = ClaimIdentity::identity(1, 'project', 5, 'delivery_risk');
        $a = ClaimIdentity::digest($identity, 1, 'At risk of slipping.');
        $b = ClaimIdentity::digest($identity, 2, 'At risk of slipping.');
        $c = ClaimIdentity::digest($identity, 1, 'On track.');
        self::assertNotSame($a, $b);
        self::assertNotSame($a, $c);
    }

    public function test_invalid_input_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ClaimIdentity::identity(0, 'project', 5, 'delivery_risk');
    }

    public function test_invalid_subject_type_label_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ClaimIdentity::identity(1, 'Project!', 5, 'delivery_risk');
    }
}
