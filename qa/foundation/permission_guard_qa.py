"""Independent reference model for Phase B's PermissionGuard
(app/Modules/Governance): mirrors app/Portal/Permissions.php's GRANTS table
so the guard's decision can be checked against an independent source of
truth for every role x permission x active-state combination, rather than
only re-running the same table the application already uses. If
Permissions::GRANTS ever changes without this mirror being updated, this
QA fails loudly - that is the intended, honest failure mode, not a bug to
silently work around."""
import json
import subprocess

SEED = 7801

GRANTS = {
    "owner": ["members.manage", "analytics.read", "secrets.manage", "external.execute", "projects.manage"],
    "admin": ["members.manage", "analytics.read", "projects.manage"],
    "manager": ["analytics.read"],
    "member": ["analytics.read"],
    "viewer": ["analytics.read"],
    "employee": [],
}
PERMISSIONS = ["members.manage", "analytics.read", "secrets.manage", "external.execute", "projects.manage", "unknown.permission"]


def plan(seed=SEED):
    cases = []
    roles = list(GRANTS.keys()) + ["nonexistent_role"]
    for role in roles:
        for permission in PERMISSIONS:
            for is_active in (True, False):
                cases.append({"role": role, "permission": permission, "is_active": is_active})
    return {"cases": cases}


def expected(case):
    if not case["is_active"]:
        return {"decision": False}
    grants = GRANTS.get(case["role"], [])
    return {"decision": case["permission"] in grants}


def assess(fixture, actual):
    results = []
    returned = actual.get("cases", [])
    for i, case in enumerate(fixture["cases"]):
        exp = expected(case)
        value = returned[i] if i < len(returned) else None
        row = {"id": f"PERMISSION-GUARD-{i:03d}", "status": "PASS" if value == exp else "FAIL"}
        if value != exp:
            row.update(input=case, expected=exp, actual=value)
        results.append(row)
    if len(returned) > len(fixture["cases"]):
        results.append({"id": "PERMISSION-GUARD-EXTRA", "status": "FAIL"})
    return results


def run_permission_guard(root, php, env):
    fixture = plan()
    try:
        output = subprocess.run([php, str(root/"qa/foundation/permission_guard_fixture.php")], cwd=root, env=env,
                                 input=json.dumps(fixture).encode(), stdout=subprocess.PIPE,
                                 stderr=subprocess.DEVNULL, timeout=45, check=True)
        if len(output.stdout) > 1024*1024:
            raise ValueError("Permission guard response exceeds budget")
        results = assess(fixture, json.loads(output.stdout))
    except (OSError, ValueError, TypeError, subprocess.SubprocessError):
        return {"status": "BLOCKED", "reason": "permission_guard_fixture_failed", "seed": SEED}
    return {"status": "PASS" if all(r["status"] == "PASS" for r in results) else "FAIL",
            "seed": SEED, "results": results}
