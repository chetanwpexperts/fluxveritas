# OutraQHQ 2027 roadmap — development progress

Tracks increments against `docs/architecture/roadmap-2027.md` (83-PR planning baseline, not a numbering commitment). Statuses: NOT_STARTED, IN_PROGRESS, IMPLEMENTED, CI_PENDING, FAILED, BLOCKED, MERGED, VALIDATED.

| ID | Module | Branch | PR | Status | Notes |
|---|---|---|---|---|---|
| Truth-01 | Evidence provenance and identity | `truth-evidence-provenance` | #78 | MERGED | Tenant-scoped SHA-256 identity/digest for captured business events; live observation descriptors for EvidenceEngine findings. 4 feature + unit tests, CI green on all 16 checks before merge. See `docs/architecture/evidence-provenance.md`. |
| Truth-02 | Claim and evidence relationship engine (A2) | `truth-claim-evidence-graph` | #79 | MERGED | Structured claims, typed evidence relationships (supports/contradicts/insufficient), duplicate-evidence collapse, revision history, retraction lifecycle. 4 unit + 9 feature tests, all 122 pre-existing tests still passing. First CI run failed `ModuleBoundaryTest` (new `app/Modules/Claims` files had no declared owner in `module-policy.json`); fixed by registering "Claims" in the modules list, then all 17 checks passed before merge. See `docs/architecture/claim-evidence-engine.md`. |
| Truth-03 | Evidence reliability and confidence (A3) | — | — | NOT_STARTED | |
| Truth-04 | Contradiction detection (A4) | — | — | NOT_STARTED | Existing `app/Portal/ConflictDetector.php` already covers entity-linked event/source contradiction for confirmed comparisons — extend rather than duplicate. |
| Truth-05 | Temporal truth and evidence freshness (A5) | — | — | NOT_STARTED | |
| Truth-06 | Explainable intelligence verification (A6) | — | — | NOT_STARTED | |

Phases B (identity/governance/firewall/trust), C (agent interop/business brain), D (predictive/digital twin), E (autonomy/learning), F (financial), G (memory/time machine), H (compliance), I (commercial release validation) are all NOT_STARTED as of this entry.

## Known environment constraint
This execution sandbox has PHP 8.3.6; `composer.lock` pins `symfony/*` v8.2.0 which requires PHP >=8.4.1, and the ondrej/php PPA is unreachable through the sandbox's network allowlist. `composer install` cannot complete here, so new code is verified by `php -l` syntax-lint and manual review against existing passing tests' patterns, not by running the suite locally. GitHub Actions CI (PHP 8.4 runners) is the real test gate for every PR from this session — do not treat a merge here as validated until its CI run is confirmed green.
