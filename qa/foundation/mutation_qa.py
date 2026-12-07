"""Curated source mutants, executed in fresh PHP interpreters without editing the checkout."""
import hashlib
import json
import subprocess
import tempfile
from pathlib import Path
from model_qa import plan as model_plan, projection_reference
from business_qa import plan as business_plan

PROJECTION="app/Modules/Simulation/Domain/GoalProjection.php"
COMPARISON="app/Modules/Simulation/Application/CompareScenarios.php"
MUTANTS=(
    ("null-as-zero",PROJECTION,"$observed === null ? null :","$observed === null ? 0 :"),
    ("reverse-direction",PROJECTION,"? -$delta : $delta","? $delta : -$delta"),
    ("remove-floor",PROJECTION,"max(0, $raw)","$raw"),
    ("reverse-gap",PROJECTION,"max(0, $target - $projected)","max(0, $projected - $target)"),
    ("wrong-clamp-flag",PROJECTION,"$raw < 0","$raw <= 0"),
    ("reverse-net",COMPARISON,"$benefit - $cost","$cost - $benefit"),
    ("add-cost",COMPARISON,"$benefit - $cost","$benefit + $cost"),
)

def mutate(source,old,new):
    if source.count(old)!=1 or old==new:
        raise ValueError("Mutation anchor missing or ambiguous")
    return source.replace(old,new,1)

def compare(group,cases,actual):
    if not isinstance(actual,list) or len(actual)!=len(cases):
        raise ValueError("Incomplete mutation evidence")
    if group==PROJECTION:
        expected=[projection_reference(case) for case in cases]
    else:
        expected=[case["benefit"]-case["cost"] for case in cases]
    return [i for i,(a,b) in enumerate(zip(actual,expected)) if a!=b]

def run_mutations(root,php,env):
    results=[]
    originals={p:(root/p).read_text() for p in (PROJECTION,COMPARISON)}
    hashes={p:hashlib.sha256(s.encode()).hexdigest() for p,s in originals.items()}
    cases={PROJECTION:model_plan()["projection"],COMPARISON:business_plan()["money"]}
    with tempfile.TemporaryDirectory(prefix="mutants-",dir=env["HOME"]) as temp:
        tmp=Path(temp)
        def execute(group,source):
            file=tmp/"mutant.php"
            file.write_text(source)
            subprocess.run([php,"-l",str(file)],cwd=root,env=env,stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,check=True,timeout=5)
            payload={"group":group,"file":str(file),"cases":cases[group]}
            out=subprocess.run([php,str(root/"qa/foundation/mutation_fixture.php")],cwd=root,env=env,
                input=json.dumps(payload).encode(),stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,
                check=True,timeout=15)
            if len(out.stdout)>1024*1024:
                raise ValueError("Mutation evidence exceeds budget")
            return compare(group,cases[group],json.loads(out.stdout))
        baseline_ok=True
        for group,source in originals.items():
            try:
                mismatches=execute(group,source)
                status="PASS" if not mismatches else "FAIL"
            except (OSError,ValueError,TypeError,subprocess.SubprocessError):
                status="BLOCKED";mismatches=[]
            results.append({"id":"MUT-BASELINE-"+Path(group).stem,"status":status,"mismatches":len(mismatches)})
            baseline_ok=baseline_ok and status=="PASS"
        for name,group,old,new in MUTANTS:
            row={"id":"MUT-"+name,"status":"BLOCKED","classification":"NOT_RUN"}
            if baseline_ok:
                try:
                    mismatches=execute(group,mutate(originals[group],old,new))
                    row.update(status="PASS" if mismatches else "FAIL",
                        classification="KILLED" if mismatches else "SURVIVED",mismatches=len(mismatches),
                        first_counterexample=mismatches[0] if mismatches else None)
                except (OSError,ValueError,TypeError,subprocess.SubprocessError):
                    row.update(classification="INVALID_OR_BLOCKED")
            results.append(row)
    unchanged=all((root/p).read_text()==s for p,s in originals.items())
    results.append({"id":"MUT-SOURCE-UNCHANGED","status":"PASS" if unchanged else "FAIL"})
    killed=sum(r.get("classification")=="KILLED" for r in results)
    return {"status":"PASS" if all(r["status"]=="PASS" for r in results) else "FAIL",
        "source_sha256":hashes,"mutants":len(MUTANTS),"killed":killed,
        "score_percent":round(100*killed/len(MUTANTS),2),"results":results}
