<?php
declare(strict_types=1);

namespace App\Modules\Claims\Contracts;

/** Internal service: callers must authorize the organization and the acting user before invocation. */
interface ClaimGraph
{
    /** Idempotent: returns the existing claim unchanged if the identity already exists. */
    public function open(int $organizationId, string $subjectType, int $subjectId, string $claimKey, string $statement, int $createdBy): array;

    /** Records a new statement version and appends the prior statement to revision history. Fails on a retracted claim. */
    public function revise(int $organizationId, string $identity, string $statement, int $changedBy): array;

    /**
     * Links one piece of evidence to a claim with a typed relationship.
     * relationship must be one of: supports, contradicts, insufficient.
     * Linking the same evidence identity twice is a no-op (idempotent), so duplicate
     * evidence can never be counted twice as independent corroboration.
     * Fails if the evidence identity does not exist for this organization, or the claim is retracted.
     */
    public function linkEvidence(int $organizationId, string $identity, string $evidenceIdentity, string $relationship, int $createdBy): array;

    /** Fails on an already-retracted claim. */
    public function retract(int $organizationId, string $identity, int $changedBy): array;

    /** Full tenant-scoped claim graph: current statement, lifecycle status, evidence counts and revision history. */
    public function find(int $organizationId, string $identity): ?array;

    /**
     * Raw evidence links for a claim: each entry is
     * ['evidence_identity'=>string, 'relationship'=>string, 'created_at'=>string].
     * Returns an empty array for an unknown claim (callers should check find() first
     * if distinguishing "claim missing" from "claim has no evidence" matters).
     */
    public function evidenceLinks(int $organizationId, string $identity): array;

    /**
     * The claim's internal numeric row id, for callers in other modules that need a
     * stable foreign-key reference to this specific claim (e.g. an adjudication record).
     * Null if the claim does not exist for this organization. Never exposed to end users.
     */
    public function rowId(int $organizationId, string $identity): ?int;
}
