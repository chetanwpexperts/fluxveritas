# Independent OutraQHQ launch checklist
Target domain: outraqhq.com (canonical host must be chosen consistently with redirects and APP_URL). This release replaces the old product only after explicit cutover approval. The production and historical staging branches are different applications. Never merge or migrate them as if they were the new main branch.

## Before public access
- [ ] Back up old production code, DB, configuration and original APP_KEY securely; confirm restore and retention obligations. Keep old app and database intact. Determine notice/export/access arrangements for existing customers; no automatic migration.
- [ ] Use a separate release root, database/user, session/cache/queue and dedicated FPM pool. Verify target paths and credentials without printing them. Never deploy into /cdata/outraqhq or /cdata/outraqhq-staging.
- [ ] Back up new staging DB and key before applying pending additive migrations. Test on isolated copy. Never run migrate:fresh or destructive rollback on existing data.
- [ ] Prepare HTTPS staging using deployment templates, real mail transport, secure cookies, email verification, queue and scheduler. Run portal:production-check and dependency audit. Test actual outbound mail and password recovery.
- [ ] Browser test desktop and mobile: registration, verification, login, invitation roles, project/task lifecycle, marketplace, connector configuration, synthetic signed webhook, mapping preview, alerts, approved workflow, assistant, reports, plan limits, logout and password reset. Exercise two organizations and denied access. Test only authorized real providers.
- [ ] Verify backups with actual isolated restore, health monitoring, worker restart and scheduler operation. Benchmark realistic concurrent requests; no production capacity claim until measured.
- [ ] Confirm privacy notice, terms, support/contact channel, customer data handling and retention policy before public registration. Pricing, checkout, taxes and renewals are not implemented; launch free/pilot only.
- [ ] Verify landing content, canonical URL, HTTPS redirects, CSP, mobile usability and no broken links. Nonproduction pages use noindex; private staging requires access restriction (noindex is not security).
- [ ] Agree maintenance window and rollback plan. Save old Nginx configuration and check syntax before reload. Switch only after explicit approval; retain old DB/code/key and do not delete or overwrite them.
- [ ] Verify public registration and mail, health, queue, scheduler and logs after cutover. Roll back routing if critical checks fail; reconcile any newly collected data before restoring service.

This checklist is not evidence that deployment or browser testing has happened. Existing CI checks cover automated regressions, dependency audit, database engines, backup drills, webhook concurrency and deployment templates; they do not replace live validation.

## Branding
Public product and workspace name: OutraQHQ. Set APP_NAME=OutraQHQ in the new deployment environment before rebuilding config caches. Keep existing repository, service names, database names, paths and internal engine names unchanged for this release; do not rename infrastructure or change the original APP_KEY. The old production application remains separate until authorized cutover.
