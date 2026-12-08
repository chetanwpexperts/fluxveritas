"""Independent reference model for Truth-06 (app/Modules/Explanation):
verifies ExplanationComposer's pass-through fields, evidence mapping and
narrative text exactly reproduce the documented composition rule, given
synthetic claim/reliability/adjudication inputs. Expectations are computed
here independently, never by calling the PHP implementation under test."""
import json
import random
import subprocess

SEED = 7601
EVIDENCE_STATES = ("insufficient", "supported", "contradicted", "contested")
COVERAGES = ("insufficient", "single_source", "multi_source")
FRESHNESSES = ("unknown", "current", "stale")
VERIFICATIONS = ("unknown", "not_independently_verified")


def _claim(identity, statement, status, evidence_state, counts):
    return {"identity": identity, "statement": statement, "status": status,
            "evidence_state": evidence_state, "evidence_counts": counts}


def _reliability(coverage, freshness, verification):
    return {"coverage": coverage, "freshness": freshness, "verification_state": verification,
            "historical_reliability": "insufficient_data"}


def plan(seed=SEED):
    rng = random.Random(seed)
    cases = [
        {"claim": _claim("c1", "At risk.", "open", "insufficient", {"supports": 0, "contradicts": 0, "insufficient": 0}),
         "links": [], "reliability": _reliability("insufficient", "unknown", "unknown"), "adjudication": None},
        {"claim": _claim("c2", "At risk.", "open", "supported", {"supports": 2, "contradicts": 0, "insufficient": 0}),
         "links": [{"evidence_identity": "ev1", "relationship": "supports", "created_at": "2026-01-01 00:00:00"}],
         "reliability": _reliability("multi_source", "current", "not_independently_verified"), "adjudication": None},
        {"claim": _claim("c3", "At risk.", "open", "contested", {"supports": 1, "contradicts": 1, "insufficient": 0}),
         "links": [], "reliability": _reliability("single_source", "current", "not_independently_verified"), "adjudication": None},
        {"claim": _claim("c4", "At risk.", "open", "contested", {"supports": 1, "contradicts": 1, "insufficient": 0}),
         "links": [], "reliability": _reliability("multi_source", "current", "not_independently_verified"),
         "adjudication": {"resolution": "supported", "rationale": "Retracted source.", "resolved_at": "2026-02-01 00:00:00"}},
        {"claim": _claim("c5", "At risk.", "retracted", "contradicted", {"supports": 0, "contradicts": 1, "insufficient": 0}),
         "links": [], "reliability": _reliability("single_source", "stale", "not_independently_verified"), "adjudication": None},
    ]
    for i in range(60):
        evidence_state = rng.choice(EVIDENCE_STATES)
        counts = {"supports": rng.randint(0, 3), "contradicts": rng.randint(0, 3), "insufficient": rng.randint(0, 3)}
        n_links = rng.randint(0, 3)
        links = [{"evidence_identity": f"ev{i}-{j}", "relationship": rng.choice(["supports", "contradicts", "insufficient"]),
                  "created_at": f"2026-01-{(j % 28) + 1:02d} 00:00:00"} for j in range(n_links)]
        reliability = _reliability(rng.choice(COVERAGES), rng.choice(FRESHNESSES), rng.choice(VERIFICATIONS))
        adjudication = None
        if evidence_state in ("contested", "contradicted") and rng.random() < 0.5:
            adjudication = {"resolution": rng.choice(["supported", "contradicted", "unresolved"]),
                             "rationale": f"Synthetic rationale {i}.", "resolved_at": "2026-03-01 00:00:00"}
        cases.append({
            "claim": _claim(f"c{i}-synth", f"Statement {i}.", rng.choice(["open", "retracted"]), evidence_state, counts),
            "links": links, "reliability": reliability, "adjudication": adjudication,
        })
    return {"cases": cases}


def _narrative(case):
    claim, reliability, adjudication = case["claim"], case["reliability"], case["adjudication"]
    counts = claim["evidence_counts"]
    sentences = [
        "This claim is currently {}: {} piece(s) of evidence support it, {} contradict it, and {} are marked insufficient.".format(
            claim["evidence_state"], counts["supports"], counts["contradicts"], counts["insufficient"]),
    ]
    verification = "no evidence attached yet to verify" if reliability["verification_state"] == "unknown" \
        else reliability["verification_state"].replace("_", " ")
    sentences.append("Evidence coverage is {}, freshness is {}, and this claim has {}.".format(
        reliability["coverage"], reliability["freshness"], verification))
    if claim["evidence_state"] in ("contested", "contradicted"):
        if adjudication is None:
            sentences.append("This contradiction has not yet been resolved by a human reviewer.")
        else:
            sentences.append('A human reviewer resolved this as "{}": {}'.format(
                adjudication["resolution"], adjudication["rationale"]))
    return " ".join(sentences)


def expected(case):
    claim, reliability, adjudication = case["claim"], case["reliability"], case["adjudication"]
    return {
        "conclusion": claim["evidence_state"],
        "confidence_summary": {
            "coverage": reliability["coverage"], "freshness": reliability["freshness"],
            "verification_state": reliability["verification_state"], "historical_reliability": reliability["historical_reliability"],
        },
        "evidence": [{"evidence_identity": l["evidence_identity"], "relationship": l["relationship"], "linked_at": l["created_at"]}
                     for l in case["links"]],
        "adjudication": adjudication,
        "narrative": _narrative(case),
    }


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
                                 stderr=subprocess.DEVNULL, timeout=45, check=True)
        if len(output.stdout) > 1024*1024:
            raise ValueError("Explanation response exceeds budget")
        results = assess(fixture, json.loads(output.stdout))
    except (OSError, ValueError, TypeError, subprocess.SubprocessError):
        return {"status": "BLOCKED", "reason": "explanation_fixture_failed", "seed": SEED}
    return {"status": "PASS" if all(r["status"] == "PASS" for r in results) else "FAIL",
            "seed": SEED, "results": results}
