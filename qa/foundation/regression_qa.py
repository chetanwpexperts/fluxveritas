"""Normalize QA evidence, classify regressions, and emit redacted defect records."""
import hashlib
import json
import re
import sys
from pathlib import Path

SUITES=("http","laboratory","browser","api_database","models","business","ai_adversarial",
        "security","performance","chaos","mutation")
STATES={"PASS","FAIL","BLOCKED","NOT_TESTED","INCONCLUSIVE"}
SAFE_ID=re.compile(r"[A-Za-z0-9_.-]{1,160}\Z")
MAX_ROWS=10000
MAX_BYTES=8*1024*1024

def fingerprint(suite,id):
    return hashlib.sha256(("outraq-qa-v1\0"+suite+"\0"+id).encode()).hexdigest()[:24]

def normalize(report):
    if report.get("schema_version")!=1 or report.get("environment")!="disposable-ci-sqlite":
        raise ValueError("Unsupported evidence schema")
    out={}
    def add(suite,id,status,mandatory=True):
        if not isinstance(id,str) or not SAFE_ID.fullmatch(id) or status not in STATES:
            raise ValueError("Invalid result identity or state")
        key=fingerprint(suite,id)
        if key in out or len(out)>=MAX_ROWS:
            raise ValueError("Duplicate or excessive result identities")
        out[key]={"fingerprint":key,"suite":suite,"scenario":id,"status":status,"mandatory":mandatory}
    for suite in SUITES:
        section={"results":report.get("results",[])} if suite=="http" else report.get(suite,{})
        rows=section.get("results",[])
        if not isinstance(rows,list):
            raise ValueError("Invalid result collection")
        if suite!="http":
            add(suite,"SUITE-GATE",section.get("status","BLOCKED"))
        for row in rows:
            add(suite,row["id"],row["status"])
        if suite=="ai_adversarial" and section.get("known_gap"):
            gap=section["known_gap"]
            add(suite,gap["id"],gap["status"],False)
    for suite,expected in (("inventory","DISCOVERED"),("generation","GENERATED")):
        section=report.get(suite,{})
        status="PASS" if section.get("status")==expected else "BLOCKED"
        if suite=="generation" and section.get("missing_policy_routes"):
            status="FAIL"
        add(suite,"SUITE-GATE",status)
    return out

def classify(current,baseline=None):
    entries=[]
    for key,row in sorted(current.items()):
        old=baseline.get(key) if baseline is not None else None
        status=row["status"]
        prior=old["status"] if old else None
        if baseline is None:
            change="UNBASELINED"
        elif old is None:
            change="NEW_PASS" if status=="PASS" else "NEW_DEFECT" if status=="FAIL" else "NEW_GAP"
        elif prior=="PASS" and status!="PASS":
            change="REGRESSION" if status=="FAIL" else "COVERAGE_LOSS"
        elif prior!="PASS" and status=="PASS":
            change="RECOVERED"
        elif prior==status:
            change="UNCHANGED"
        else:
            change="STATE_CHANGED"
        entries.append({**row,"previous_status":prior,"change":change})
    if baseline is not None:
        for key,row in sorted(baseline.items()):
            if key not in current:
                entries.append({**row,"previous_status":row["status"],"status":"NOT_TESTED","change":"MISSING_SCENARIO"})
    return entries

def load(path):
    p=Path(path)
    if p.stat().st_size>MAX_BYTES:
        raise ValueError("Evidence size budget")
    return json.loads(p.read_text())

def build(report,baseline=None):
    entries=classify(normalize(report),normalize(baseline) if baseline is not None else None)
    defects=[r for r in entries if r["status"]!="PASS"]
    return {"schema_version":1,"baseline_available":baseline is not None,
            "scenario_count":len(entries),"defects":defects,
            "counts":{state:sum(r["status"]==state for r in entries) for state in sorted(STATES)},
            "changes":{kind:sum(r["change"]==kind for r in entries) for kind in sorted({r["change"] for r in entries})},
            "results":entries}

def main():
    import argparse
    p=argparse.ArgumentParser()
    p.add_argument("report")
    p.add_argument("--baseline")
    p.add_argument("--output",required=True)
    args=p.parse_args()
    try:
        output=build(load(args.report),load(args.baseline) if args.baseline else None)
        Path(args.output).write_text(json.dumps(output,indent=2)+"\n")
    except (OSError,ValueError,TypeError,KeyError,AttributeError):
        Path(args.output).write_text(json.dumps({"schema_version":1,"status":"BLOCKED","reason":"invalid_or_missing_evidence"})+"\n")
        return 1
    return 0

if __name__=="__main__":
    raise SystemExit(main())
