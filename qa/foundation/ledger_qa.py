"""Independent reference checks for Governance-01 (agent action ledger).
Decisions are recomputed from the documented precedence (unknown agent,
revoked, suspended, sponsor inactive, principal inactive, scope not granted)
and the chain-verification outcome after an injected edit or deletion is
predicted from position alone, never by calling the PHP implementation."""
import json
import random
import subprocess

SEED = 8201
GRANTED = ("claims.read", "reports.read")
ASKED = ("claims.read", "claims.write", "reports.read")
LIFECYCLE = {"suspend": ({"active"}, "suspended"), "reinstate": ({"suspended"}, "active"),
             "revoke": ({"active", "suspended"}, "revoked")}
OPS = ("attempt", "attempt", "attempt", "attempt", "suspend", "reinstate", "revoke",
       "sponsor_off", "sponsor_on", "principal_off", "principal_on", "ghost")


def plan(seed=SEED):
    rng = random.Random(seed)
    cases = [
        {"ops": [{"op": "attempt", "scope": "claims.read", "principal": False}], "tamper": None},
        {"ops": [{"op": "attempt", "scope": "claims.write", "principal": True}], "tamper": None},
        {"ops": [{"op": "attempt", "scope": "claims.read", "principal": False}] * 3, "tamper": {"kind": "edit", "at": 2}},
        {"ops": [{"op": "attempt", "scope": "claims.read", "principal": False}] * 3, "tamper": {"kind": "delete", "at": 2}},
        # Deleting the newest entry leaves a shorter but internally consistent chain:
        # a documented limitation of an un-anchored hash chain.
        {"ops": [{"op": "attempt", "scope": "claims.read", "principal": False}] * 3, "tamper": {"kind": "delete", "at": 3}},
        {"ops": [{"op": "principal_off"}, {"op": "attempt", "scope": "claims.read", "principal": True},
                 {"op": "sponsor_off"}, {"op": "attempt", "scope": "claims.read", "principal": True},
                 {"op": "revoke"}, {"op": "attempt", "scope": "claims.read", "principal": False},
                 {"op": "ghost", "scope": "claims.read"}], "tamper": None},
    ]
    for _ in range(60):
        ops = []
        for _ in range(rng.randint(1, 10)):
            choice = rng.choice(OPS)
            if choice in ("attempt", "ghost"):
                ops.append({"op": choice, "scope": rng.choice(ASKED), "principal": rng.random() < 0.5})
            else:
                ops.append({"op": choice})
        attempts = sum(1 for o in ops if o["op"] in ("attempt", "ghost"))
        tamper = None
        if attempts and rng.random() < 0.5:
            tamper = {"kind": rng.choice(("edit", "delete")), "at": rng.randint(1, attempts)}
        cases.append({"ops": ops, "tamper": tamper})
    return {"cases": cases}


def decide(known, status, sponsor, principal, scope):
    if not known:
        return "unknown_agent"
    if status == "revoked":
        return "agent_revoked"
    if status != "active":
        return "agent_suspended"
    if not sponsor:
        return "sponsor_inactive"
    if principal is False:
        return "principal_inactive"
    if scope not in GRANTED:
        return "scope_not_granted"
    return None


def expected(case):
    status, sponsor, principal_active = "active", True, True
    steps = []
    entries = 0
    for op in case["ops"]:
        kind = op["op"]
        if kind in ("attempt", "ghost"):
            principal = (principal_active if op.get("principal") else None) if kind == "attempt" else None
            reason = decide(kind == "attempt", status, sponsor, principal, op["scope"])
            steps.append({"decision": "denied" if reason else "allowed", "reason": reason})
            entries += 1
        elif kind in LIFECYCLE:
            allowed, to = LIFECYCLE[kind]
            if status in allowed:
                status = to
                steps.append({"ok": True})
            else:
                steps.append({"ok": False})
        else:
            if kind == "sponsor_off":
                sponsor = False
            elif kind == "sponsor_on":
                sponsor = True
            elif kind == "principal_off":
                principal_active = False
            elif kind == "principal_on":
                principal_active = True
            steps.append({"ok": True})
    tamper = case["tamper"]
    if tamper is None:
        verify = {"valid": True, "entries": entries, "first_invalid_sequence": None}
    elif tamper["kind"] == "edit":
        verify = {"valid": False, "entries": tamper["at"], "first_invalid_sequence": tamper["at"]}
    elif tamper["at"] == entries:
        verify = {"valid": True, "entries": entries - 1, "first_invalid_sequence": None}
    else:
        verify = {"valid": False, "entries": tamper["at"], "first_invalid_sequence": tamper["at"]}
    return {"steps": steps, "verify": verify}


def assess(fixture, actual):
    results = []
    returned = actual.get("cases", [])
    for i, case in enumerate(fixture["cases"]):
        exp = expected(case)
        value = returned[i] if i < len(returned) else None
        row = {"id": f"LEDGER-{i:03d}", "status": "PASS" if value == exp else "FAIL"}
        if value != exp:
            row.update(input=case, expected=exp, actual=value)
        results.append(row)
    if len(returned) > len(fixture["cases"]):
        results.append({"id": "LEDGER-EXTRA", "status": "FAIL"})
    return results


def run_ledger(root, php, env):
    fixture = plan()
    try:
        output = subprocess.run([php, str(root/"qa/foundation/ledger_fixture.php")], cwd=root, env=env,
                                 input=json.dumps(fixture).encode(), stdout=subprocess.PIPE,
                                 stderr=subprocess.DEVNULL, timeout=45, check=True)
        if len(output.stdout) > 1024*1024:
            raise ValueError("Ledger response exceeds budget")
        results = assess(fixture, json.loads(output.stdout))
    except (OSError, ValueError, TypeError, subprocess.SubprocessError):
        return {"status": "BLOCKED", "reason": "ledger_fixture_failed", "seed": SEED}
    return {"status": "PASS" if all(r["status"] == "PASS" for r in results) else "FAIL",
            "seed": SEED, "results": results}
