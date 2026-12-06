# Infrastructure and presentation extraction — first vertical slice

GoalMeasurementReader is an internal, tenant-keyed read port; DatabaseGoalMeasurementReader owns the existing measurement SQL and UTC window calculations. BusinessGoals still authorizes the active owner and derives organization from the authenticated actor before calling the port. The port is not an authorization service or an externally callable API. No additional actor lookup or database query was introduced; existing captured_at Carbon return type is preserved at the compatibility facade.

Simulation's HTTP controller now lives in Modules/Simulation/Presentation. Routes retain names, paths, methods, middleware, validation, view data and status behavior; the old controller class is moved rather than duplicated. Existing simulation and goals tests are retained. Additional tests cover source absence versus zero, foreign tenant data and unauthorized access before measurement. Existing write transactions, schema, and UI are unchanged.

This is an incremental extraction, not complete database ownership isolation: the adapter still reads multiple legacy tables and EventFeed. Future approved read contracts and explicit actor context are required before exposing cross-module query access. CI and benchmark equivalence must be verified before merging.
