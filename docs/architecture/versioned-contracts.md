# Versioned DTOs and actor context

ActorContext v1 carries positive tenant and actor identifiers, not a role, credential or authentication proof. Construct it only from an authenticated principal; never deserialize it from an untrusted request as authorization. AuthorizedGoalReader is the first reusable infrastructure boundary: re-read current membership, activity and owner role before invoking the existing internal measurement port. This read is not atomic with subsequent permission changes; stronger transactional checks are required for writes and external execution.

GoalMeasurement v1 is immutable and explicitly distinguishes missing source from observed zero; serialization includes schema_version and UTC capture time. Add new versions explicitly when incompatible changes are required. Existing BusinessGoals facade and public routes remain unchanged to preserve query budgets and compatibility; migration of its callers to the new authorized boundary is deferred until benchmark and integration validation. The old GoalMeasurementReader remains an internal trusted read port, not an externally callable authorization endpoint.

Tests cover invalid identifiers, unknown versus zero, UTC serialization, mismatched tenants, missing actor and revoked role. No new dependency or migration. This is the first reusable contract increment, not full platform-wide context enforcement.
