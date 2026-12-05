# Security hardening — initial pass

Implemented: canonical production host check, same-origin portal CSP (inline CSS remains allowed), anti-framing, nosniff, no-referrer, permissions policy and no-store for authenticated and credential recovery pages. The landing page is excluded from CSP pending its separate asset audit. Application exception responses and upstream static files require proxy-level header coverage. Do not assume all security properties are proven by these tests.

Run `php artisan portal:production-check` before deployment. It reports only configuration names and never secrets. This is a preflight check, not a substitute for an infrastructure audit. Use a dedicated HTTPS hostname, trusted proxy configuration, database sessions, secure encrypted cookies, real mail transport and verified-email enforcement. Configure the reverse proxy to reject unexpected hosts, apply HSTS after HTTPS validation, cap body size, omit sensitive URLs from access logs and serve only public/. Never expose .env, storage or source files.

Known outstanding work:
- Live DNS pinning/egress/redirect tests for REST and MCP; leave their host allowlists empty and MCP execution disabled.
- Full authorization matrix, concurrent role changes, revocation and invitation security review.
- MFA, session race handling, recovery rate limits by account, verified email delivery.
- Storage quotas, retention, encrypted backups and restore exercises.
- Migration rollback audit, real PostgreSQL/MySQL test matrix and load tests.
- Dependency audit via composer audit; CI reports audit outcome separately.
- CSP coverage of landing and error pages; browser-level testing and accessibility.
- No penetration test or production certification has been performed.
