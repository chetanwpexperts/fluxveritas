"""Independent coverage/freshness/verification reference checks for Truth-03
(app/Modules/Reliability). Expectations are computed here from the documented
policy in app/Modules/Reliability/Domain/ReliabilityPolicy.php's docblocks,
never by calling the PHP implementation under test."""
import itertools
import json
import random
import subprocess

SEED = 7301
FRESHNESS_WINDOW_DAYS = 30
MULTI_SOURCE_THRESHOLD = 2


def plan(seed=SEED):
    rng = random.Random(seed)
    cases = [{"links": []}]
    relationships = ("supports", "contradicts", "insufficient")
    ages = (0, FRESHNESS_WINDOW_DAYS, FRESHNESS_WINDOW_DAYS + 1, 90)
    for rel, age in itertools.product(relationships, ages):
        cases.append({"links": [{"relationship": rel, "age_days": age}]})
    # Duplicate relinking of the same evidence must not inflate coverage past single_source,
    # and must keep the relationship the link already carries (insertOrIgnore keeps the first).
    for rel in relationships:
        cases.append({"links": [
            {"relationship": rel, "age_days": 5},
            {"relationship": rel, "age_days": 5, "duplicate_of": 0},
            {"relationship": rel, "age_days": 5, "duplicate_of": 0},
        ]})
    # Two distinct supporting sources => multi_source.
    cases.append({"links": [
        {"relationship": "supports", "age_days": 10},
        {"relationship": "supports", "age_days": 20},
    ]})
    # Freshness must reflect the most recently captured evidence regardless of its
    # relationship type, including when the freshest item merely contradicts the claim.
    cases.append({"links": [
        {"relationship": "supports", "age_days": 90},
        {"relationship": "contradicts", "age_days": 1},
    ]})
    cases.append({"links": [
        {"relationship": "supports", "age_days": 1},
        {"relationship": "contradicts", "age_days": 90},
    ]})
    for _ in range(60):
        n = rng.randint(0, 4)
        links = []
        for j in range(n):
            if j > 0 and rng.random() < 0.3:
                dup = rng.randrange(j)
                links.append({"relationship": links[dup]["relationship"], "age_days": links[dup]["age_days"], "duplicate_of": dup})
            else:
                links.append({"relationship": rng.choice(relationships), "age_days": rng.randint(0, 120)})
        cases.append({"links": links})
    return {"cases": cases}


def expected(case):
    links = case["links"]
    if not links:
        return {"coverage": "insufficient", "freshness": "unknown", "verification_state": "unknown"}
    # Resolve each link to the identity marker it actually shares evidence with, following
    # duplicate_of chains of any depth (a duplicate of a duplicate still names the same
    # underlying evidence identity, captured once at its original age_days).
    identity_of = []
    age_of_identity = {}
    for i, link in enumerate(links):
        if "duplicate_of" in link:
            identity = identity_of[link["duplicate_of"]]
        else:
            identity = i
            age_of_identity[identity] = link["age_days"]
        identity_of.append(identity)
    distinct_supports = set()
    min_age = None
    for i, link in enumerate(links):
        identity = identity_of[i]
        if link["relationship"] == "supports":
            distinct_supports.add(identity)
        age = age_of_identity[identity]
        if min_age is None or age < min_age:
            min_age = age
    coverage = "insufficient" if not distinct_supports else ("single_source" if len(distinct_supports) == 1 else "multi_source")
    freshness = "current" if min_age <= FRESHNESS_WINDOW_DAYS else "stale"
    return {"coverage": coverage, "freshness": freshness, "verification_state": "not_independently_verified"}


def assess(fixture, actual):
    results = []
    returned = actual.get("cases", [])
    for i, case in enumerate(fixture["cases"]):
        exp = expected(case)
        value = returned[i] if i < len(returned) else None
        row = {"id": f"RELIABILITY-{i:03d}", "status": "PASS" if value == exp else "FAIL"}
        if value != exp:
            row.update(input=case, expected=exp, actual=value)
        results.append(row)
    if len(returned) > len(fixture["cases"]):
        results.append({"id": "RELIABILITY-EXTRA", "status": "FAIL"})
    return results


def run_reliability(root, php, env):
    fixture = plan()
    try:
        output = subprocess.run([php, str(root/"qa/foundation/reliability_fixture.php")], cwd=root, env=env,
                                 input=json.dumps(fixture).encode(), stdout=subprocess.PIPE,
                                 stderr=subprocess.DEVNULL, timeout=45, check=True)
        if len(output.stdout) > 1024*1024:
            raise ValueError("Reliability response exceeds budget")
        results = assess(fixture, json.loads(output.stdout))
    except (OSError, ValueError, TypeError, subprocess.SubprocessError):
        return {"status": "BLOCKED", "reason": "reliability_fixture_failed", "seed": SEED}
    return {"status": "PASS" if all(r["status"] == "PASS" for r in results) else "FAIL",
            "seed": SEED, "results": results}
