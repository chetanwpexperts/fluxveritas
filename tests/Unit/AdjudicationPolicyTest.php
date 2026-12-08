<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Adjudication\Domain\AdjudicationPolicy;
use PHPUnit\Framework\TestCase;

final class AdjudicationPolicyTest extends TestCase
{
    public function test_valid_resolutions(): void
    {
        self::assertTrue(AdjudicationPolicy::isValidResolution('supported'));
        self::assertTrue(AdjudicationPolicy::isValidResolution('contradicted'));
        self::assertTrue(AdjudicationPolicy::isValidResolution('unresolved'));
        self::assertFalse(AdjudicationPolicy::isValidResolution('maybe'));
        self::assertFalse(AdjudicationPolicy::isValidResolution(''));
    }

    public function test_adjudicable_evidence_states(): void
    {
        self::assertTrue(AdjudicationPolicy::isAdjudicable('contested'));
        self::assertTrue(AdjudicationPolicy::isAdjudicable('contradicted'));
        self::assertFalse(AdjudicationPolicy::isAdjudicable('supported'));
        self::assertFalse(AdjudicationPolicy::isAdjudicable('insufficient'));
    }
}
