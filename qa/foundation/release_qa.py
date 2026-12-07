"""Release evidence: distinguish scenario execution, route traceability and actual readiness."""
import argparse
import json
from pathlib import Path
from regression_qa import normalize, load, SUITES

# Explicit foundation suite minimums. Counts are not a replacement for semantic oracles.
MIN_CASES={"http":8,"laboratory":63,"browser":7,"api_database":13,"models":232,
           "business":262,"ai_adversarial":19,"security":15,"performance":5,"chaos":9,"mutation":10}

# Reviewed mappings of existing independent authenticated/HTTP scenarios.
# Each link is a narrow tested behavior, never a claim of complete route coverage.
LINKS={
    ("GET","/goals/{id}"):[("security","SEC-OWN-GOAL"),("security","SEC-FOREIGN-GOAL"),("security","SEC-VIEWER-GOALS")],
    ("POST","/goals/{id}/archive"):[("security","SEC-FOREIGN-ARCHIVE"),("security","SEC-CSRF"),("security","SEC-VIEWER-MUTATION")],
    ("POST","/members/{id}/update"):[("security","SEC-FOREIGN-MEMBER"),("security","SEC-SELF-UPDATE"),("security","SEC-OWNER-ROLE-INVALID"),("security","SEC-ADMIN-PROMOTION")],
    ("POST","/login"):[("security","SEC-OWNER-LOGIN"),("security","SEC-VIEWER-LOGIN"),("security","SEC-ADMIN-LOGIN")],
    ("POST","/register"):[("browser","BROWSER-REGISTER")],
    ("POST","/logout"):[("browser","BROWSER-LOGOUT"),("security","SEC-SESSION-ISOLATION")],
    ("POST","/email/verification-notification"):[("browser","BROWSER-RESEND")],
    ("GET","/email/verify/{id}/{hash}"):[("browser","BROWSER-SIGNED-LINK")],
    ("GET","/up"):[("performance","PERF-HEALTH-1"),("performance","PERF-HEALTH-2"),("performance","PERF-HEALTH-4")],
}

def build(report):
    normalized=list(normalize(report).values())
    indexed={(r["suite"],r["scenario"]):r for r in normalized}
    mandatory=[r for r in normalized if r["mandatory"]]
    failures=[r for r in mandatory if r["status"]!="PASS"]
    gates=[]
    def gate(id,ok):
        gates.append({"id":id,"status":"PASS" if ok else "FAIL"})
    gate("RELEASE-MANDATORY-RESULTS",bool(mandatory) and not failures)
    for suite,minimum in MIN_CASES.items():
        count=sum(r["suite"]==suite and r["scenario"]!="SUITE-GATE" and r["mandatory"] for r in normalized)
        gate("RELEASE-MIN-"+suite,count>=minimum)
    generated=report.get("generation",{}).get("scenarios",[])
    gate("RELEASE-GENERATED-COMPLETE",bool(generated) and all(
        ("http",s["id"]) in indexed and indexed[("http",s["id"])]["status"]=="PASS" for s in generated))
    routes=report.get("inventory",{}).get("routes",[])
    tables=report.get("inventory",{}).get("tables",[])
    gate("RELEASE-INVENTORY-PRESENT",bool(routes) and bool(tables))
    generated_links={}
    for s in generated:
        generated_links.setdefault((s["method"],s["route_template"]),[]).append(("http",s["id"]))
    route_rows=[]
    for route in routes:
        key=(route["method"],route["uri"])
        links=[("http",id) for id in route.get("scenario_ids",[])]
        if not route.get("domain"):
            links+=generated_links.get(key,[])+LINKS.get(key,[])
        links=sorted(set(links))
        states=[indexed.get(link,{}).get("status","NOT_TESTED") for link in links]
        status="NOT_TESTED" if not links else "PARTIAL_EVIDENCE" if all(s=="PASS" for s in states) else "EVIDENCE_GAP"
        route_rows.append({"id":route["id"],"method":key[0],"uri":key[1],"status":status,
            "scenario_links":[{"suite":suite,"scenario":id,"status":state} for (suite,id),state in zip(links,states)]})
    covered=sum(r["status"]=="PARTIAL_EVIDENCE" for r in route_rows)
    gaps=[r for r in route_rows if r["status"]!="PARTIAL_EVIDENCE"]
    gate("RELEASE-LINKED-EVIDENCE",not any(r["status"]=="EVIDENCE_GAP" for r in route_rows))
    optional=[r for r in normalized if not r["mandatory"] and r["status"]!="PASS"]
    foundation=all(g["status"]=="PASS" for g in gates)
    # No blanket release approval. Even mapped routes have only partial behavioral evidence.
    return {"schema_version":1,"foundation_status":"PASS" if foundation else "FAIL",
        "production_release_status":"NOT_CERTIFIED","production_blockers":[
            "route_behavior_not_exhaustively_verified","schema_invariants_not_exhaustively_verified",
            "independent_suite_sqlite_only","external_integrations_and_disaster_recovery_not_certified"]+
            (["unresolved_optional_intelligence_gaps"] if optional else []),
        "gates":gates,"mandatory_nonpass":failures,"known_gaps":optional,
        "scenario_counts":{"mandatory":len(mandatory),"passed":sum(r["status"]=="PASS" for r in mandatory)},
        "route_traceability":{"total":len(route_rows),"partial_evidence":covered,"gaps":len(gaps),
            "linked_pass_percent":round(100*covered/len(route_rows),2) if route_rows else None,"routes":route_rows},
        "schema_inventory":{"tables":len(tables),"fully_verified":0,
            "unverified_tables":[t["table"] for t in tables]}}

def main():
    p=argparse.ArgumentParser()
    p.add_argument("report")
    p.add_argument("--output",required=True)
    args=p.parse_args()
    try:
        result=build(load(args.report))
    except (OSError,ValueError,TypeError,KeyError,AttributeError):
        result={"schema_version":1,"foundation_status":"BLOCKED","production_release_status":"NOT_CERTIFIED",
                "reason":"invalid_or_missing_evidence"}
    Path(args.output).write_text(json.dumps(result,indent=2)+"\n")
    return 0 if result["foundation_status"]=="PASS" else 1

if __name__=="__main__":
    raise SystemExit(main())
