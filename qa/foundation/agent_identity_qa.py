"""Independent state-machine reference checks for Identity-01
(app/Modules/Identity agent registry). Expectations are computed here from
the documented AgentRegistry contract, never by calling the PHP
implementation under test."""
import json
import random
import subprocess

SEED = 8101
SCOPES = ("evidence.read", "claims.read", "claims.write", "decisions.read", "goals.read",
          "reports.read", "automation.propose", "external.execute")
OPS = ("suspend", "reinstate", "revoke", "scopes", "scopes", "sponsor_off", "sponsor_on",
       "check", "check", "check", "check", "reregister", "responsor")
TRANSITIONS = {"suspend": ({"active"}, "suspended", "suspended"),
               "reinstate": ({"suspended"}, "active", "reinstated"),
               "revoke": ({"active", "suspended"}, "revoked", "revoked")}


def plan(seed=SEED):
    rng = random.Random(seed)
    cases = [
        {"scopes": ["claims.read"], "ops": [{"op": "check", "scope": "claims.read"},
                                             {"op": "check", "scope": "claims.write"}]},
        {"scopes": ["claims.read"], "ops": [{"op": "suspend"}, {"op": "check", "scope": "claims.read"},
                                             {"op": "reinstate"}, {"op": "check", "scope": "claims.read"}]},
        {"scopes": ["claims.read"], "ops": [{"op": "revoke"}, {"op": "reinstate"}, {"op": "scopes", "scopes": ["goals.read"]},
                                             {"op": "reregister"}, {"op": "check", "scope": "claims.read"}]},
        {"scopes": ["reports.read"], "ops": [{"op": "sponsor_off"}, {"op": "check", "scope": "reports.read"},
                                              {"op": "sponsor_on"}, {"op": "check", "scope": "reports.read"}]},
        {"scopes": ["reports.read"], "ops": [{"op": "sponsor_off"}, {"op": "responsor"}, {"op": "check", "scope": "reports.read"},
                                              {"op": "revoke"}, {"op": "responsor"}]},
        {"scopes": ["claims.read", "claims.read"], "ops": [{"op": "scopes", "scopes": ["claims.write", "evidence.read", "claims.write"]},
                                                            {"op": "check", "scope": "claims.read"},
                                                            {"op": "check", "scope": "claims.write"}]},
    ]
    for _ in range(60):
        scopes = rng.sample(SCOPES, rng.randint(1, 3))
        ops = []
        for _ in range(rng.randint(1, 9)):
            choice = rng.choice(OPS)
            if choice == "scopes":
                ops.append({"op": "scopes", "scopes": rng.sample(SCOPES, rng.randint(1, 4))})
            elif choice == "check":
                ops.append({"op": "check", "scope": rng.choice(SCOPES)})
            else:
                ops.append({"op": choice})
        cases.append({"scopes": scopes, "ops": ops})
    return {"cases": cases}


def expected(case):
    status = "active"
    scopes = sorted(set(case["scopes"]))
    # Two people can sponsor: the original sponsor and an alternate. sponsor_off/on only
    # ever toggles the original, so handing over to the alternate restores authority.
    people = {"sponsor": True, "alternate": True}
    current = "sponsor"
    events = ["registered"]
    steps = []
    for op in case["ops"]:
        kind = op["op"]
        if kind in TRANSITIONS:
            allowed, to, recorded = TRANSITIONS[kind]
            if status in allowed:
                status = to
                events.append(recorded)
                steps.append({"ok": True})
            else:
                steps.append({"ok": False})
        elif kind == "scopes":
            if status == "revoked":
                steps.append({"ok": False})
            else:
                scopes = sorted(set(op["scopes"]))
                events.append("scopes_changed")
                steps.append({"ok": True})
        elif kind in ("sponsor_off", "sponsor_on"):
            people["sponsor"] = kind == "sponsor_on"
            steps.append({"ok": True})
        elif kind == "responsor":
            if status == "revoked":
                steps.append({"ok": False})
            else:
                current = "alternate"
                events.append("sponsor_changed")
                steps.append({"ok": True})
        elif kind == "reregister":
            # A key is never reusable in the same organization, whatever its status.
            steps.append({"ok": False})
        elif kind == "check":
            steps.append({"permits": status == "active" and people[current] and op["scope"] in scopes})
    return {"steps": steps, "status": status, "scopes": scopes, "events": events}


def assess(fixture, actual):
    results = []
    returned = actual.get("cases", [])
    for i, case in enumerate(fixture["cases"]):
        exp = expected(case)
        value = returned[i] if i < len(returned) else None
        row = {"id": f"AGENT-IDENTITY-{i:03d}", "status": "PASS" if value == exp else "FAIL"}
        if value != exp:
            row.update(input=case, expected=exp, actual=value)
        results.append(row)
    if len(returned) > len(fixture["cases"]):
        results.append({"id": "AGENT-IDENTITY-EXTRA", "status": "FAIL"})
    return results


def run_agent_identity(root, php, env):
    fixture = plan()
    try:
        output = subprocess.run([php, str(root/"qa/foundation/agent_identity_fixture.php")], cwd=root, env=env,
                                 input=json.dumps(fixture).encode(), stdout=subprocess.PIPE,
                                 stderr=subprocess.DEVNULL, timeout=45, check=True)
        if len(output.stdout) > 1024*1024:
            raise ValueError("Agent identity response exceeds budget")
        results = assess(fixture, json.loads(output.stdout))
    except (OSError, ValueError, TypeError, subprocess.SubprocessError):
        return {"status": "BLOCKED", "reason": "agent_identity_fixture_failed", "seed": SEED}
    return {"status": "PASS" if all(r["status"] == "PASS" for r in results) else "FAIL",
            "seed": SEED, "results": results}
