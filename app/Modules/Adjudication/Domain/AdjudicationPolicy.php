<?php
declare(strict_types=1);

namespace App\Modules\Adjudication\Domain;

final class AdjudicationPolicy
{
    public const RESOLUTIONS = ['supported', 'contradicted', 'unresolved'];

    /** A claim can only be adjudicated while its evidence actually disagrees or is unproven. */
    public const ADJUDICABLE_EVIDENCE_STATES = ['contested', 'contradicted'];

    public static function isValidResolution(string $resolution): bool
    {
        return in_array($resolution, self::RESOLUTIONS, true);
    }

    public static function isAdjudicable(string $evidenceState): bool
    {
        return in_array($evidenceState, self::ADJUDICABLE_EVIDENCE_STATES, true);
    }
}
