"""Independent reference model for Phase B's governance access audit
(app/Modules/Governance): every valid record() call is logged as its own
row, even one identical to the row before it, and recent() returns the
newest N in reverse-chronological order. Expectations are computed here
from the documented contract, never by calling the PHP implementation
under test."""
import json
import random
import re
import subprocess

SEED = 7701
VALID_PERMISSION = re.compile(r"^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)*$")
PERMISSIONS = ["members.manage", "analytics.read", "secrets.manage", "Invalid.Perm", "", "external.execute"]
DECISIONS = ["allowed", "denied", "maybe"]


def _is_valid(record):
    permission = record["permission"]
    decision = record["decision"]
    reason = record.get("reason")
    if permission == "" or len(permission) > 64 or not VALID_PERMISSION.match(permission):
        return False
    if decision not in ("allowed", "denied"):
        return False
    if reason is not None and len(reason) > 1000:
        return False
    return True


def plan(seed=SEED):
    rng = random.Random(seed)
    cases = [
        {"records": [{"permission": "members.manage", "decision": "allowed"}], "limit": 10},
        {"records": [{"permission": "members.manage", "decision": "allowed"},
                     {"permission": "members.manage", "decision": "allowed"}], "limit": 10},
        {"records": [{"permission": "Invalid.Perm", "decision": "allowed"}], "limit": 10},
        {"records": [{"permission": "members.manage", "decision": "maybe"}], "limit": 10},
        {"records": [{"permission": "members.manage", "decision": "allowed", "reason": "x" * 1001}], "limit": 10},
        {"records": [{"permission": "a.b", "decision": "allowed"}, {"permission": "a.b", "decision": "denied"},
                     {"permission": "a.b", "decision": "allowed"}], "limit": 2},
    ]
    for _ in range(45):
        n = rng.randint(0, 8)
        records = [{"permission": rng.choice(PERMISSIONS), "decision": rng.choice(DECISIONS)} for _ in range(n)]
        limit = rng.randint(1, 10)
        cases.append({"records": records, "limit": limit})
    return {"cases": cases}


def expected(case):
    results = []
    valid = []
    for record in case["records"]:
        if _is_valid(record):
            results.append({"ok": True, "permission": record["permission"], "decision": record["decision"]})
            valid.append(record["decision"])
        else:
            results.append({"ok": False})
    limit = case["limit"]
    limited = valid[-limit:][::-1] if limit > 0 else []
    return {
        "records": results,
        "total_count": len(valid),
        "limited_count": len(limited),
        "limited_decisions": limited,
    }


def assess(fixture, actual):
    results = []
    returned = actual.get("cases", [])
    for i, case in enumerate(fixture["cases"]):
        exp = expected(case)
        value = returned[i] if i < len(returned) else None
        row = {"id": f"ACCESS-AUDIT-{i:03d}", "status": "PASS" if value == exp else "FAIL"}
        if value != exp:
            row.update(input=case, expected=exp, actual=value)
        results.append(row)
    if len(returned) > len(fixture["cases"]):
        results.append({"id": "ACCESS-AUDIT-EXTRA", "status": "FAIL"})
    return results


def run_access_audit(root, php, env):
    fixture = plan()
    try:
        output = subprocess.run([php, str(root/"qa/foundation/access_audit_fixture.php")], cwd=root, env=env,
                                 input=json.dumps(fixture).encode(), stdout=subprocess.PIPE,
                                 stderr=subprocess.DEVNULL, timeout=45, check=True)
        if len(output.stdout) > 1024*1024:
            raise ValueError("Access audit response exceeds budget")
        results = assess(fixture, json.loads(output.stdout))
    except (OSError, ValueError, TypeError, subprocess.SubprocessError):
        return {"status": "BLOCKED", "reason": "access_audit_fixture_failed", "seed": SEED}
    return {"status": "PASS" if all(r["status"] == "PASS" for r in results) else "FAIL",
            "seed": SEED, "results": results}
