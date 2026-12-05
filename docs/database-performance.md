# Database performance — first pass

Integration and webhook listings now use simple pagination (25 records). Latest sync run selection happens in SQL, not by loading all historical runs into PHP. Explicit indexes support tenant listings, task access, and sync recovery. No event retention or destructive data migration is introduced.

The compatibility workflow runs the existing feature suite on MySQL 8.4 and PostgreSQL 17, using disposable CI databases, in addition to existing SQLite CI. Results must be verified before claiming database compatibility. The newest index migration has an explicit rollback test. Do not run rollback tests against production.

The original 2026_05_02 migration conditionally creates tables and its down() drops the pre-existing Laravel users table. This is unsafe for rollback on an established installation. Do not roll back across that historical migration; restore a tested backup instead. A future migration baseline/recovery plan is required. Adding the non-null organization_id to an existing populated users table also needs a separately planned backfill; do not assume an existing production schema matches main.

Remaining: EXPLAIN on representative datasets, measured load tests, connection quotas, retention and storage policy, production schema inventory, backup/restore exercises. Index creation can lock large tables; schedule maintenance and test against a staging copy.
