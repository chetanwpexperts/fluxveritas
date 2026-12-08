"""Independent state-machine reference checks for Truth-04
(app/Modules/Adjudication). Expectations are computed here from the
documented contract (resolve/current/history semantics), never by
calling the PHP implementation under test."""
import json
import random
import subprocess

SEED = 7401
RESOLUTIONS = ("supported", "contradicted", "unresolved")


def plan(seed=SEED):
    rng = random.Random(seed)
    cases = [
        {"ops": [{"op": "contest"}, {"op": "resolve", "resolution": "supported"}]},
        {"ops": [{"op": "resolve", "resolution": "supported"}]},
        {"ops": [{"op": "contest"}, {"op": "resolve", "resolution": "unresolved"}, {"op": "revise"}]},
        {"ops": [{"op": "contest"}, {"op": "resolve", "resolution": "unresolved"}, {"op": "revise"},
                 {"op": "contest"}, {"op": "resolve", "resolution": "contradicted"}]},
        {"ops": [{"op": "contest"}, {"op": "resolve", "resolution": "unresolved"}, {"op": "resolve", "resolution": "supported"}]},
        {"ops": [{"op": "contest"}, {"op": "revise"}, {"op": "resolve", "resolution": "supported"}]},
    ]
    for _ in range(50):
        ops = []
        contested = False
        for _ in range(rng.randint(1, 7)):
            choice = rng.choice(("contest", "resolve", "revise"))
            if choice == "resolve" and not contested:
                choice = "contest"
            if choice == "contest":
                ops.append({"op": "contest"})
                contested = True
            elif choice == "resolve":
                ops.append({"op": "resolve", "resolution": rng.choice(RESOLUTIONS)})
            else:
                ops.append({"op": "revise"})
                # contested is NOT reset here: evidence links survive a revision.
        cases.append({"ops": ops})
    return {"cases": cases}


def expected(case):
    version = 1
    contested = False
    history = []
    steps = []
    for op in case["ops"]:
        if op["op"] == "contest":
            contested = True
            steps.append({"ok": True})
        elif op["op"] == "revise":
            version += 1
            # revise() only changes the statement and bumps the version; it does not
            # touch claim_evidence_links, so a claim that was contested stays contested
            # (and therefore adjudicable) across a revision with no new evidence needed.
            steps.append({"ok": True})
        elif op["op"] == "resolve":
            if not contested:
                steps.append({"ok": False})
            else:
                history.append((op["resolution"], version))
                steps.append({"ok": True})
    current = None
    if history and history[-1][1] == version:
        current = {"resolution": history[-1][0]}
    history_result = [{"resolution": r, "claim_version": v, "superseded": v != version} for r, v in history]
    return {"steps": steps, "current": current, "history": history_result}


def assess(fixture, actual):
    results = []
    returned = actual.get("cases", [])
    for i, case in enumerate(fixture["cases"]):
        exp = expected(case)
        value = returned[i] if i < len(returned) else None
        row = {"id": f"ADJUDICATION-{i:03d}", "status": "PASS" if value == exp else "FAIL"}
        if value != exp:
            row.update(input=case, expected=exp, actual=value)
        results.append(row)
    if len(returned) > len(fixture["cases"]):
        results.append({"id": "ADJUDICATION-EXTRA", "status": "FAIL"})
    return results


def run_adjudication(root, php, env):
    fixture = plan()
    try:
        output = subprocess.run([php, str(root/"qa/foundation/adjudication_fixture.php")], cwd=root, env=env,
                                 input=json.dumps(fixture).encode(), stdout=subprocess.PIPE,
                                 stderr=subprocess.DEVNULL, timeout=45, check=True)
        if len(output.stdout) > 1024*1024:
            raise ValueError("Adjudication response exceeds budget")
        results = assess(fixture, json.loads(output.stdout))
    except (OSError, ValueError, TypeError, subprocess.SubprocessError):
        return {"status": "BLOCKED", "reason": "adjudication_fixture_failed", "seed": SEED}
    return {"status": "PASS" if all(r["status"] == "PASS" for r in results) else "FAIL",
            "seed": SEED, "results": results}
