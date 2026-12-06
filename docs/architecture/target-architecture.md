# Target architecture
Proposed domain-driven modular monolith, extracted incrementally from the current Laravel application. Keep one deployment and existing database initially. Module public contracts carry tenant/actor IDs and typed immutable DTOs, not query builders or Eloquent models.

| Proposed owner | Existing reusable implementation |
|---|---|
| Identity/Tenancy | Permissions, ProjectAccess, account middleware |
| Integrations | FluxConnect, EventFeed read adapter |
| Automation | FluxAutomation, RuleEngine |
| Evidence/Truth | EvidenceEngine, EntityMapping, ConflictDetector |
| Decisions/Goals | DecisionEngine, BusinessGoals |
| Memory/Learning | BusinessMemory, OutcomeLearning |
| Simulation | ImpactSimulator |
| AI/Governance | FluxAI, FluxMcp, Integrations |
| Projects/Reporting/Billing | existing portal controllers and services |

Core contracts must be small, stable and free of business-domain dependencies. Domain -> no infrastructure; application -> domain and ports; infrastructure/presentation -> application contracts. Cross-domain reads use explicit read ports, writes use owner commands. Preserve synchronous transactional rule-to-workflow trigger until an outbox design proves equivalent. Independent QA runs in disposable environments and communicates through public interfaces, read-only test probes and seeded fixtures.

Proposed infrastructure budget: 4 CPU cores, 15 GiB RAM shared with other apps; 133 GB free last reported. Begin with one bounded worker pool and one QA job at a time off production; benchmark before choosing limits. No claim of capacity from a single snapshot.
