"""Independent reference model for Truth-05 (app/Modules/Temporal):
reconstructing a claim's statement/version, evidence_state and freshness
as of a past point in time. Expectations are computed here from the
documented contract, never by calling the PHP implementation under test."""
import json
import random
import subprocess
from datetime import datetime, timedelta

SEED = 7501
FMT = "%Y-%m-%d %H:%M:%S"
EPOCH = datetime(2026, 1, 1)
FRESHNESS_WINDOW_DAYS = 30


def ts(days):
    return (EPOCH + timedelta(days=days)).strftime(FMT)


def plan(seed=SEED):
    rng = random.Random(seed)
    cases = [
        {"created_at": ts(0), "events": [{"op": "revise", "version": 1, "at": ts(10)}],
         "queries": [ts(-5), ts(5), ts(10), ts(15)]},
        {"created_at": ts(0), "events": [
            {"op": "link", "relationship": "supports", "at": ts(5)},
            {"op": "link", "relationship": "contradicts", "at": ts(20)},
        ], "queries": [ts(2), ts(10), ts(25)]},
        {"created_at": ts(0), "events": [{"op": "link", "relationship": "supports", "at": ts(5)}],
         "queries": [ts(10), ts(40)]},
        {"created_at": ts(0), "events": [
            {"op": "revise", "version": 1, "at": ts(10)},
            {"op": "revise", "version": 2, "at": ts(20)},
            {"op": "link", "relationship": "supports", "at": ts(15)},
        ], "queries": [ts(-1), ts(12), ts(25)]},
        {"created_at": ts(0), "events": [], "queries": [ts(-1), ts(0), ts(100)]},
    ]
    for _ in range(45):
        events = []
        version = 1
        day = 0
        for _ in range(rng.randint(0, 6)):
            day += rng.randint(1, 10)
            if rng.random() < 0.4:
                events.append({"op": "revise", "version": version, "at": ts(day)})
                version += 1
            else:
                relationship = rng.choice(["supports", "contradicts", "insufficient"])
                events.append({"op": "link", "relationship": relationship, "at": ts(day)})
        max_day = day + 5
        queries = sorted({ts(rng.randint(-5, max_day + 20)) for _ in range(rng.randint(1, 4))})
        cases.append({"created_at": ts(0), "events": events, "queries": queries})
    return {"cases": cases}


def _query(case, as_of_str):
    as_of = datetime.strptime(as_of_str, FMT)
    created_at = datetime.strptime(case["created_at"], FMT)
    if as_of < created_at:
        return {"existed": False}
    version = 1
    statement = "Statement v1."
    revisions = []
    links = []
    for event in case["events"]:
        if event["op"] == "revise":
            revisions.append((version, statement, datetime.strptime(event["at"], FMT)))
            version += 1
            statement = f"Statement v{version}."
        else:
            at = datetime.strptime(event["at"], FMT)
            links.append((event["relationship"], at, at))
    version_in_effect, statement_in_effect = version, statement
    for v, stmt, changed_at in revisions:
        if as_of < changed_at:
            version_in_effect, statement_in_effect = v, stmt
            break
    counts = {"supports": 0, "contradicts": 0, "insufficient": 0}
    most_recent_captured = None
    for relationship, created, captured in links:
        if created <= as_of:
            counts[relationship] += 1
            if most_recent_captured is None or captured > most_recent_captured:
                most_recent_captured = captured
    if counts["supports"] > 0 and counts["contradicts"] > 0:
        evidence_state = "contested"
    elif counts["contradicts"] > 0:
        evidence_state = "contradicted"
    elif counts["supports"] > 0:
        evidence_state = "supported"
    else:
        evidence_state = "insufficient"
    if most_recent_captured is None:
        freshness = "unknown"
    else:
        freshness = "current" if (as_of - most_recent_captured).days <= FRESHNESS_WINDOW_DAYS else "stale"
    return {"existed": True, "version_in_effect": version_in_effect, "statement": statement_in_effect,
            "evidence_state": evidence_state, "evidence_counts": counts, "freshness": freshness}


def expected(case):
    return {"queries": [_query(case, q) for q in case["queries"]]}


def assess(fixture, actual):
    results = []
    returned = actual.get("cases", [])
    for i, case in enumerate(fixture["cases"]):
        exp = expected(case)
        value = returned[i] if i < len(returned) else None
        row = {"id": f"TEMPORAL-{i:03d}", "status": "PASS" if value == exp else "FAIL"}
        if value != exp:
            row.update(input=case, expected=exp, actual=value)
        results.append(row)
    if len(returned) > len(fixture["cases"]):
        results.append({"id": "TEMPORAL-EXTRA", "status": "FAIL"})
    return results


def run_temporal(root, php, env):
    fixture = plan()
    try:
        output = subprocess.run([php, str(root/"qa/foundation/temporal_fixture.php")], cwd=root, env=env,
                                 input=json.dumps(fixture).encode(), stdout=subprocess.PIPE,
                                 stderr=subprocess.DEVNULL, timeout=45, check=True)
        if len(output.stdout) > 1024*1024:
            raise ValueError("Temporal response exceeds budget")
        results = assess(fixture, json.loads(output.stdout))
    except (OSError, ValueError, TypeError, subprocess.SubprocessError):
        return {"status": "BLOCKED", "reason": "temporal_fixture_failed", "seed": SEED}
    return {"status": "PASS" if all(r["status"] == "PASS" for r in results) else "FAIL",
            "seed": SEED, "results": results}
