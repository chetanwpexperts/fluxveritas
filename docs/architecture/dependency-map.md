# Initial class dependency map
Observed concrete edges (not exhaustive):

| Caller | Dependency | Boundary issue |
|---|---|---|
| DecisionEngine | EvidenceEngine, BusinessGoals, EntityMapping, ConflictDetector, OutcomeLearning | concrete portal coupling |
| EvidenceEngine | ProjectAccess, EventFeed, Permissions, DB, route() | shared data and presentation coupling |
| BusinessGoals | EventFeed, models, DB | direct reads across projects, sync and workflows |
| BusinessMemory | EvidenceEngine, BusinessDecision, BusinessDecisionReview, Organization, DB | persistence and locking |
| OutcomeLearning | BusinessMemory, BusinessDecisionReview | read scope and persistence |
| ConflictDetector | EntityMapping, DB | shared entity and project-integration reads |
| ImpactSimulator | BusinessGoals | concrete goal service |
| BusinessAssistant | ProjectAccess, EventFeed, CommandCenter, Permissions, DB | cross-domain read model |
| RuleEngine | EventFeed, BusinessRule, BusinessAlert, WorkflowEngine via app() | hidden service locator edge; atomic trigger |
| WorkflowEngine | ActionRegistry, rule/alert/workflow models, DB | shared model ownership |
| SyncEngine | Registry, ToolConnection, IntegrationEvent, ResourceLimits, DB | quota and persistence coupling |
| AiExecution | AiGateway, ProviderCatalog, EventFeed, AI/organization models, DB | external adapter and quota |
| ExecutionService | DiscoveryClient, McpConnection, McpRun, User, DB | external action boundary |
| ProjectAccess | Permissions, DB | framework query builder exposed |
| BusinessGoalController | BusinessGoals, BusinessGoalObservation | query orchestration inside controller |

No cycle is asserted absent a complete graph. Next: generate PHP AST-based edges (imports, same-namespace types, inheritance, traits, static calls and container resolution), report unresolved dynamic edges and strongly connected components; baseline existing violations before enforcement. Explicitly review cross-module writes, migration foreign keys, view queries and scheduled jobs.
