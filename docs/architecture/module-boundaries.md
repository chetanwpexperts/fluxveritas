# Module ownership and initial architecture gate

Existing application paths are explicitly inventoried in module-policy.json, with legacy ownership labels. New files must have an approved module and layer or be explicitly reviewed into the legacy inventory. This is a migration fence, not an assertion that old modules are isolated.

New code goes under app/Modules/<Module>/<Layer>. Contracts are the public cross-module interface. Domain and Contracts have no cross-module or framework dependencies. Application can use other modules' contracts; Infrastructure and Presentation wire adapters and application services. Existing code can call contracts; the composition root may wire implementations. Existing legacy class edges are reported but not frozen yet. The next audit increment must baseline individual legacy edges and review cycles, database writes and transaction ownership.

Run `php artisan test --filter=ModuleBoundaryTest` or `php tests/Architecture/report.php` after installing Composer dev dependencies. The normal Unit suite automatically executes the guard. No new package or production autoload changes.

The AST scanner resolves static class-name references (including aliases and class constants) via the already locked nikic/php-parser v5.10.0. Dynamic strings, global helper calls, runtime container bindings, SQL ownership, Blade code and namespace/path consistency are not fully enforced here. The report is not a complete runtime dependency graph and no claim of cycle-free architecture is made. Tests cover positive and negative guard examples. Existing runtime behavior is untouched.

CI baseline: PR #53 authenticated HTTP load 1129s; PR #54 410s, both successful, approximately 64% reduction. Other existing checks remain intact.
