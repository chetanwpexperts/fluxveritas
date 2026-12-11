# B4: audited enforcement points

B1 built the access audit, B3 the guard that records a decision while making it. B4 sets the logging policy and applies it to the real app.

**Policy: audit where access is enforced, not where it is displayed.** A check that ends in a 403 is a security decision and is recorded, allowed or denied. A check that only decides what to show - a nav link, a dashboard tile, which report types appear - is not; recording those would write several rows on every page view and bury the decisions that matter.

`App\Portal\AuditedPermission::enforce()` is the enforcement-point helper: it calls `PermissionGuard::check()` and aborts 403 unless allowed. A user with no organization is refused without an audit row, because there is no tenant to scope one to (and `Permissions::allows()` would deny them anyway).

Wired in this increment, the only two places that enforced a `Permissions::GRANTS` permission with a 403:
- `MembershipController` (`members.manage`) - every Members action.
- `IntelligenceController` (`analytics.read`).

Left on plain `Permissions::allows()`, by policy: nav and dashboard visibility (`nav.blade.php`, `dashboard.blade.php`, `DashboardPreferences`, `DashboardController`, `WorkspaceReports`, `BusinessAssistant`, `CommandCenter`, `EvidenceEngine`) and `ProjectAccess::manage()`, which scopes which projects a query returns rather than refusing access, and runs on every project query.

Owner-only areas that check `$user->role === 'owner'` directly (billing, AI settings, MCP, agents) don't go through `Permissions::GRANTS` at all; moving them onto named permissions is a separate change, not done here.

4 feature tests: allowed and denied decisions recorded on the Members and Intelligence pages, a dashboard view writing no audit rows, and decisions staying inside the actor's organization. No new QA fixture: the decision logic is already covered by `permission_guard_qa.py`; this increment is wiring.
