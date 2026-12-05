# Workspace resource limits

Operator defaults: 50 polling connections (GitHub/GitLab/REST combined), 50 webhook sources, 20 MCP connections, 100,000 combined imported events, 200 new sync runs per UTC day. Existing connection updates and event duplicates remain allowed at quota. Existing data is never deleted automatically. New writes above the event quota fail atomically. Webhook quota rejection returns 429. Polling run errors use a fixed event_quota code. Daily run quota applies to currently connected sources; deleting a connection deletes its run history, so this is not a durable billing counter. Limits are row counts, not disk-byte quotas.

Organization locks serialize quota checks on MySQL/PostgreSQL. SQLite is for development and tests; it does not implement row locks. No network calls occur inside quota lock transactions. Existing owners above a limit can still delete or update connections.

`php artisan portal:prune-sync-history 123` previews up to 500 eligible rows for a single organization. Add `--apply` to delete. Terminal runs older than at least 90 days only; latest run per connection and queued/running runs are retained. No scheduled cleanup. Imported events and webhook deduplication IDs, security/audit logs, AI and MCP records are not pruned by this command. Back up before applying. No production operation has been performed.

Further work: durable daily usage ledger, byte/storage quotas, account signup abuse protection, retention policy for events and other histories, concurrent stress tests, and recovery drills.
