"""Independent reference checks for Truth-06 (app/Modules/Explanation).
Expectations are computed here from the documented contracts of Truth-02
(claim graph), Truth-03 (reliability), Truth-04 (adjudication) and Truth-06
(explanation), never by calling the PHP implementation under test.

Evidence is referred to by the index of the op that captured it ("e0", "e1",
...), so the fixture maps real identities back to these labels."""
import json
import random
import subprocess

SEED = 7601
RELATIONSHIPS = ("supports", "contradicts", "insufficient")
RESOLUTIONS = ("supported", "contradicted", "unresolved")
REASON_CODES = {"supports": "supporting_evidence", "contradicts": "contradicting_evidence",
                "insufficient": "insufficient_evidence_links"}
CAVEAT_ORDER = ("no_evidence", "single_source", "stale_evidence", "freshness_unknown",
                "not_independently_verified", "historical_reliability_unavailable",
                "adjudication_overrides_evidence", "evidence_added_since_adjudication")
OPS = ("link", "link", "link", "link", "relink", "resolve", "resolve", "resolve", "revise", "retract", "age", "tick", "tick")


def plan(seed=SEED):
    rng = random.Random(seed)
    cases = [
        {"ops": []},
        {"ops": [{"op": "link", "relationship": "supports"}]},
        {"ops": [{"op": "link", "relationship": "supports"}, {"op": "link", "relationship": "supports"}]},
        {"ops": [{"op": "link", "relationship": "contradicts"}, {"op": "resolve", "resolution": "supported"}]},
        {"ops": [{"op": "link", "relationship": "supports"}, {"op": "link", "relationship": "contradicts"},
                 {"op": "resolve", "resolution": "unresolved"}, {"op": "tick"},
                 {"op": "link", "relationship": "supports"}]},
        {"ops": [{"op": "link", "relationship": "supports"}, {"op": "link", "relationship": "contradicts"},
                 {"op": "resolve", "resolution": "supported"}, {"op": "revise"}]},
        {"ops": [{"op": "link", "relationship": "supports"}, {"op": "age"}, {"op": "retract"},
                 {"op": "link", "relationship": "supports"}]},
        {"ops": [{"op": "link", "relationship": "supports"}, {"op": "relink", "relationship": "contradicts"}]},
        {"ops": [{"op": "resolve", "resolution": "supported"}]},
    ]
    for _ in range(80):
        ops = []
        for _ in range(rng.randint(1, 10)):
            choice = rng.choice(OPS)
            if choice in ("link", "relink"):
                ops.append({"op": choice, "relationship": rng.choice(RELATIONSHIPS)})
            elif choice == "resolve":
                ops.append({"op": "resolve", "resolution": rng.choice(RESOLUTIONS)})
            else:
                ops.append({"op": choice})
        cases.append({"ops": ops})
    return {"cases": cases}


def evidence_state(links):
    rels = {rel for rel, _ in links.values()}
    if "supports" in rels and "contradicts" in rels:
        return "contested"
    if "contradicts" in rels:
        return "contradicted"
    if "supports" in rels:
        return "supported"
    return "insufficient"


def expected(case):
    clock = 0
    version = 1
    retracted = False
    captured = []           # label per captured evidence, in capture order
    aged = set()            # labels whose captured_at was pushed past the freshness window
    links = {}              # label -> (relationship, linked_at) ; first link wins
    adjudications = []      # (resolution, claim_version, resolved_at)
    steps = []
    for op in case["ops"]:
        kind = op["op"]
        ok = True
        if kind == "link":
            label = f"e{len(captured)}"
            captured.append(label)
            if retracted:
                ok = False
            else:
                links[label] = (op["relationship"], clock)
        elif kind == "relink":
            if not links or retracted:
                ok = False
            # Linking an already-linked identity is ignored, whatever the relationship.
        elif kind == "resolve":
            if evidence_state(links) in ("contested", "contradicted"):
                adjudications.append((op["resolution"], version, clock))
            else:
                ok = False
        elif kind == "revise":
            if retracted:
                ok = False
            else:
                version += 1
        elif kind == "retract":
            if retracted:
                ok = False
            else:
                retracted = True
        elif kind == "age":
            aged.update(captured)
        elif kind == "tick":
            clock += 1
        steps.append({"ok": ok})

    state = evidence_state(links)
    current = adjudications[-1] if adjudications and adjudications[-1][1] == version else None
    resolution = current[0] if current else None

    if retracted:
        conclusion, basis = "retracted", "lifecycle"
    elif resolution:
        conclusion, basis = "adjudicated_" + resolution, "human_adjudication"
    else:
        conclusion = {"supported": "supported_by_evidence", "contradicted": "contradicted_by_evidence",
                      "contested": "contested_awaiting_review", "insufficient": "insufficient_evidence"}[state]
        basis = "evidence"

    reasons = []
    if current:
        reasons.append({"code": "human_adjudication", "resolution": resolution})
    for rel in RELATIONSHIPS:
        labels = sorted(label for label, (r, _) in links.items() if r == rel)
        if labels:
            reasons.append({"code": REASON_CODES[rel], "evidence": labels})

    supporting = sum(1 for r, _ in links.values() if r == "supports")
    coverage = "insufficient" if supporting == 0 else "single_source" if supporting == 1 else "multi_source"
    if not links:
        freshness = "unknown"
    else:
        freshness = "current" if any(label not in aged for label in links) else "stale"
    found = set()
    if not links:
        found.add("no_evidence")
    if coverage == "single_source":
        found.add("single_source")
    if freshness == "stale":
        found.add("stale_evidence")
    if links:
        found.add("not_independently_verified")
    found.add("historical_reliability_unavailable")
    if (resolution == "supported" and state == "contradicted") or (resolution == "contradicted" and state == "supported"):
        found.add("adjudication_overrides_evidence")
    if current and any(t > current[2] for _, t in links.values()):
        found.add("evidence_added_since_adjudication")
    caveats = [c for c in CAVEAT_ORDER if c in found]
    return {"steps": steps, "conclusion": conclusion, "basis": basis, "version": version,
            "reasons": reasons, "caveats": caveats}


def assess(fixture, actual):
    results = []
    returned = actual.get("cases", [])
    for i, case in enumerate(fixture["cases"]):
        exp = expected(case)
        value = returned[i] if i < len(returned) else None
        row = {"id": f"EXPLANATION-{i:03d}", "status": "PASS" if value == exp else "FAIL"}
        if value != exp:
            row.update(input=case, expected=exp, actual=value)
        results.append(row)
    if len(returned) > len(fixture["cases"]):
        results.append({"id": "EXPLANATION-EXTRA", "status": "FAIL"})
    return results


def run_explanation(root, php, env):
    fixture = plan()
    try:
        output = subprocess.run([php, str(root/"qa/foundation/explanation_fixture.php")], cwd=root, env=env,
                                 input=json.dumps(fixture).encode(), stdout=subprocess.PIPE,
                                 stderr=subprocess.DEVNULL, timeout=60, check=True)
        if len(output.stdout) > 1024*1024:
            raise ValueError("Explanation response exceeds budget")
        results = assess(fixture, json.loads(output.stdout))
    except (OSError, ValueError, TypeError, subprocess.SubprocessError):
        return {"status": "BLOCKED", "reason": "explanation_fixture_failed", "seed": SEED}
    return {"status": "PASS" if all(r["status"] == "PASS" for r in results) else "FAIL",
            "seed": SEED, "results": results}
