# Truth-06: explainable claim verification

Truths 02-04 each answer one narrow question about a claim: what the evidence says (claim graph), how much weight that evidence can bear (reliability), and what a human decided when it disagreed (adjudication). A person looking at a claim needs those answers joined up, with the reasons visible. `app/Modules/Explanation`'s `ClaimExplanation::explain()` provides that single structure. It is read-only composition over the three existing contracts; there is no new table and no new judgement logic beyond the precedence rules below.

**Conclusion and basis.** Precedence is fixed and documented in `ExplanationPolicy::conclusion()`:
1. A retracted claim is `retracted` (basis `lifecycle`), whatever else is true.
2. Otherwise, a *current* adjudication (one recorded against the claim's present version; Truth-04 supersedes it on revision) gives `adjudicated_supported` / `adjudicated_contradicted` / `adjudicated_unresolved` (basis `human_adjudication`).
3. Otherwise the evidence state speaks: `supported_by_evidence`, `contradicted_by_evidence`, `contested_awaiting_review`, `insufficient_evidence` (basis `evidence`).

**Reasons** cite the exact evidence identities behind the conclusion, grouped by relationship (supports, contradicts, insufficient), distinct and sorted. When an adjudication applies, it comes first with its resolution, rationale, claim version and time.

**Caveats** are explicit codes in a fixed order, never folded into a score: `no_evidence`, `single_source`, `stale_evidence`, `freshness_unknown`, `not_independently_verified` (true of every snapshot today, per Truth-01/03), `historical_reliability_unavailable` (Truth-03 has no outcome history yet), `adjudication_overrides_evidence` (a human resolution points the opposite way to the raw evidence state), and `evidence_added_since_adjudication` (evidence was linked strictly after the resolution, so a reviewer may want to look again; the adjudication still stands because Truth-04 only supersedes on revision).

`inputs` repeats the raw facts the explanation was built from (evidence state and counts, coverage, freshness, verification state, historical reliability, reliability policy version), so a reader can check the explanation against its sources.

**What this does not claim.** It does not produce a confidence percentage or probability, it does not verify evidence, and it answers "now" only: combining it with Truth-05's `asOf()` reconstruction for point-in-time explanations is possible follow-up work, not done here.

Tests: 9 unit tests for the pure policy (precedence, mapping, rejection of unknown inputs, reason grouping, caveat ordering and conditions); 9 feature tests for the composed service (unknown claim, no evidence, single source, contested, adjudication override, evidence after adjudication, supersession by revision, retracted + stale, tenant isolation). The independent QA Agent gained `explanation_qa.py`/`explanation_fixture.php`: a seeded reference model replays random sequences of link, relink, resolve, revise, retract, age and clock-tick operations and recomputes the expected conclusion, basis, version, reasons and caveats from the documented contracts alone; `runner.py` gates CI on it.
