# Incremental migration
1. Finish source-level graph, schema ownership and coverage audit; reconcile current capabilities with roadmap. Establish baseline tests on isolated CI.
2. Define module ownership and approved edges, architecture checks in report mode then block new violations; never weaken existing tests.
3. Extract one read contract and domain calculation at a time with characterization tests; preserve route names, permissions, response shape, database and lock ordering.
4. Introduce typed actor context, ports and event envelope; test transactional delivery, replay/idempotency and failure recovery. Do not replace atomic writes with unreliable async dispatch.
5. Establish independent QA harness and coverage traceability; validate existing modules before advanced features.
6. Deliver truth/identity/trust vertical slice with synthetic business scenario, then expand reasoning, forecasting and automation only against measured gates.

Rollback: small reversible code changes; additive compatible schema changes only in later reviewed PRs; backups and rehearsed restore before migration. No production changes in this audit. Exact PR count depends on complete audit.
