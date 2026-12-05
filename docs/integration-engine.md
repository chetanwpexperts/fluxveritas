# Integration engine

Initial slice: organization-owned encrypted AI connections, fixed provider registry, owner settings and explicit connection tests using synthetic text only. No global AI keys, no fallback, no automatic paid calls. Legacy fabricated AI summaries are disabled. Login/onboarding must be implemented before settings are usable by real customers. Do not deploy yet.

Next: authenticated tenant context and permissions; connector contract with capabilities (read, sync, webhook, write), OAuth installation per tenant, normalized events with external IDs and provenance, idempotent queued sync, signed webhook verification and replay protection, per-tenant quotas, revocation and audit trails. Start with GitHub, then GitLab, Jira, Slack, Teams, Linear and other documented APIs. Generic HTTP/OpenAPI and MCP adapters require explicit allowlists, SSRF protections, scoped credentials and human approval for writes. Universal compatibility is not automatic; each tool must expose a supported interface.

AI providers are optional API integrations. ChatGPT/Claude consumer plans are not assumed to grant API access. Never collect consumer passwords or session cookies. Future local AI requires a tenant-controlled agent or approved endpoint, not arbitrary server-side URLs. Before allowing real data, implement consent, data minimization, usage budgets, retention and provider-specific response validation.

No AI-based hiring, firing, promotion or individual performance ranking. Use team-level operational evidence and human review.

Remaining blockers: authentication and registration, tenant-aware domain models, migration fixes, connector execution and sync, CI, deployment, and privacy review.

## FluxConnect first adapter
Owner-only tool connections, encrypted tokens, fixed GitHub endpoint, explicit manual sync of latest 30 default-branch commits, unique event keys and delete cascade. No code, commit messages or author identity retained. This is a bounded snapshot, not full historical synchronization. OAuth, pagination, queues, webhooks, quotas and other adapters remain pending. Registration and CI now exist.

## Background synchronization
Manual sync now enqueues an ID-only job. Run state is queued/running/succeeded/failed, duplicate active runs coalesce under a connection lock, failures expose generic codes and owners can retry manually. Production requires a supervised `php artisan queue:work --timeout=45` and retry_after greater than 45 seconds. No automatic retry yet; stale runs after process or dispatch crashes need operator recovery (future reconciliation). Sync queue driver is for tests/development only.

## Scheduled sync and GitLab
GitLab.com numeric project IDs are supported using scoped read_api tokens and a fixed HTTPS endpoint. Both connectors import bounded recent snapshots. Owners opt into hourly sync; the scheduler processes up to 100 due connections per tick. Configure cron to run `php artisan schedule:run` each minute and a supervised queue worker with 45s timeout and retry_after above 45s. Stale running records older than 10 minutes and queued records older than 2 hours are marked failed. This is conservative recovery, not exactly-once execution; a delayed queued job will skip a failed run. Automatic backoff, full history and OAuth remain pending.

## Signed inbound events
Owners create a source with three dot-separated JSON mapping paths. POST JSON (max 64 KiB) to `/api/fluxconnect/webhooks/{uuid}` over HTTPS with `X-Flux-Timestamp` (Unix seconds) and `X-Flux-Signature` (lowercase hex HMAC-SHA256 over timestamp + '.' + exact raw body; use the displayed secret as a UTF-8 string). Five-minute clock tolerance, unique source/event IDs, first delivery wins, encrypted rotating secrets and source deletion. Only mapped ID, type and timestamp are stored; raw payload is not persisted by the receiver. IDs and types must be non-sensitive tokens. Example body: {"id":"evt-1","type":"task.created","timestamp":"2026-12-05T00:00:00Z"}. Native webhook signature schemes need adapters; arbitrary unsigned providers cannot connect directly. Webhook events currently have separate storage from polling events. Production requires HTTPS, request body limits at proxy and a privacy/retention policy. Outbound generic REST and MCP remain pending.

## Custom REST polling
Disabled by default. Deployment operator sets FLUXCONNECT_REST_HOSTS to exact vetted hostnames. HTTPS GET only, no userinfo, query, explicit ports, redirects or arbitrary headers. Bearer or X-API-Key authentication. IPv4 DNS checked on each request and pinned via cURL, proxy disabled; deploy with network egress restrictions as defense in depth. Response capped at 1 MiB and 100 items, configurable dot paths, no raw payload retained. Real network tests and egress verification are required before enabling on public SaaS. No pagination, arbitrary headers or connection-specific host approvals yet. Manual sync acts as connection test.

## Unified intelligence read model
The owner-only intelligence page combines polling and webhook records via a tenant-scoped SQL UNION ALL without copying data. Filters cover UTC calendar periods (7/30/90 days), source type and a paginated timeline. Counts represent observed imported records only; incomplete imports and overlapping sources must not be interpreted as performance or total activity. Deleting a connection removes its records from the feed. No AI calls. Rules, anomaly detection and notifications are separate pending features.

## Business rules and internal alerts
Owner-only rules evaluate observed event counts (at least/below threshold) or failed sync counts over rolling 1–168 hour windows. Event conditions may filter source and exact event type. Up to 50 rules per organization, 100 due rules per scheduler tick, 15-minute evaluation cadence. Alert only on false-to-true transitions; acknowledgment is independent, deletion cascades. Manual evaluation and enable/disable supported. No external notification, AI calls, individual evaluation or external write actions. Low event counts may reflect incomplete imports rather than actual inactivity. Scheduler must run in production. Alert records retain counts, not raw events; retention policy and additional delivery/workflow actions remain pending.

## Flux Automation
New rule alerts transactionally create one run per enabled workflow. First registered action creates an internal review item; approval defaults to required, with explicit opt-out for this local action. Owner approves/rejects; scheduler executes up to 100 queued runs per tick using a transaction and unique review-item key. History, disabling and review completion are tenant scoped. Disabled workflows cancel pending runs; rule deletion cascades. No external writes, AI calls, arbitrary code, multi-step workflows or automatic retry. Future external actions require separate authorization, idempotency and security design.
