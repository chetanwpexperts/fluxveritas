# Advanced static architecture regression guard

The existing PHPUnit gate now reports resolved PSR-4 class dependency cycles, module-level strongly connected components and unresolved App references. New modular cycles fail CI, including class cycles involving legacy and modular classes. Legacy-only cycles remain visible for investigation instead of asserting that existing code is already clean. Graphs use static references, including imports; they are conservative and do not prove runtime call cycles.

Domain, Contracts and Application additionally reject selected framework helpers, side-effect functions and dynamic function invocation. This is a targeted static guard, not a sandbox. Dynamic class strings, container bindings, namespace spoofing, SQL ownership and other side effects are not fully covered. Legacy edge-by-edge freeze remains outstanding; do not claim full legacy coupling enforcement. Existing tests and production code remain unchanged.

Run php artisan test --filter='ModuleBoundaryTest|ArchitectureGraphTest' and php tests/Architecture/report.php. The report includes class_cycles, module_cycles and unresolved_references. CI must verify results before merge.
