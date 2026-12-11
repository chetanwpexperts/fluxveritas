# Identity-01: agent identity registry

`current-state.md` records that no universal agent identity exists: AI execution, automations, MCP execution and integrations each act under whichever human triggered them, with no stable record of *which* non-human actor did something or who answers for it. This increment adds that record, in the existing `Identity` module, as a foundation the later governance, firewall and interoperability increments can build on.

**What it is.** `AgentRegistry` (Contracts) backed by `DatabaseAgentRegistry` (Infrastructure) and two new tables:
- `agent_identities`: one row per agent, tenant-scoped, with a stable SHA-256 identity derived from organization + `agent_key` (`AgentPolicy::identity`), a `kind` (`ai_assistant`, `automation`, `mcp_client`, `integration`), an accountable human `sponsor_user_id`, a `status` and a granted `scopes` set.
- `agent_identity_events`: append-only lifecycle history (`registered`, `suspended`, `reinstated`, `revoked`, `scopes_changed`) with the acting user, reason, and the status and scopes after each event.

**Rules** (pure, in `AgentPolicy`):
- Scopes come from a closed vocabulary (`evidence.read`, `claims.read`, `claims.write`, `decisions.read`, `goals.read`, `reports.read`, `automation.propose`, `external.execute`), stored distinct and sorted; at least one is required.
- Lifecycle: active ⇄ suspended, either → revoked; revoked is terminal and its scopes can no longer change. Suspend, reinstate and revoke always need a reason.
- An agent key is never reusable in the same organization, even after revocation, so history for an identity can never be split across two different agents.
- `permits()` is default-deny: true only for an existing, active agent whose sponsor is *still* an active member of the same organization and which holds that exact scope. Deactivating the sponsor removes the agent's authority without rewriting its status, so reactivating the sponsor restores it and the history stays truthful.

**What it does not claim.** An agent identity is not a credential: nothing here issues tokens or authenticates a caller. `permits()` is a necessary check, not a sufficient one; call sites keep their own tenant, role and approval checks (e.g. MCP owner approval and allowlists). Existing AI, automation and MCP paths are not yet wired to it; attributing their actions to an agent identity is follow-up work in this phase.

Tests: 6 unit tests for `AgentPolicy` (identity stability and tenant scoping, key validation, scope normalization, every lifecycle transition including terminal revocation, default-deny `permits`, reason rules); 8 feature tests (registration and history, input rejection including a sponsor from another organization, key non-reuse after revocation, full lifecycle with permits at each step, reason required, scope changes recorded and blocked after revocation, sponsor deactivation removing authority, tenant isolation). QA Agent: `agent_identity_qa.py`/`agent_identity_fixture.php`, an independent state-machine reference model over seeded sequences of suspend/reinstate/revoke/scope changes/sponsor deactivation/re-registration/permission checks, wired into `runner.py`'s CI gate.
