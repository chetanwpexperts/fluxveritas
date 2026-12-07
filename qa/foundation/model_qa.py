"""Seeded reference-model checks of projection arithmetic and delivery transitions."""
import itertools
import json
import random
import subprocess

SEED=6901

def plan(seed=SEED):
    rng=random.Random(seed)
    cases=[{"observed":o,"direction":d,"target":t,"delta":x}
           for o,d,t,x in itertools.product((None,0,1,1000000),("at_most","at_least"),(0,1,1000000),(-1000000,0,1,1000000))]
    cases.extend({"observed":rng.randint(0,1000000),"direction":rng.choice(("at_most","at_least")),
                  "target":rng.randint(0,1000000),"delta":rng.randint(-1000000,1000000)} for _ in range(128))
    traces=[]
    for outcomes in itertools.product((False,True),repeat=3):
        traces.append({"outcomes":list(outcomes),"times":[0,0,29,30,89,90,150,300]})
    return {"projection":cases,"delivery":traces}

def projection_reference(case):
    o,d,t,x=(case[k] for k in ("observed","direction","target","delta"))
    if o is None:
        return {"improvement":x,"projected":None,"gap":None,"clamped":False}
    sign={"at_most":-1,"at_least":1}[d]
    raw=o+sign*x
    p=max(0,raw)
    return {"improvement":x,"projected":p,"gap":max(0,sign*(t-p)),"clamped":raw<0}

def delivery_reference(trace):
    state="pending"
    attempts=0
    due=0
    steps=[]
    for seconds in trace["times"]:
        if state!="pending" or seconds<due:
            outcome="skipped"
        else:
            success=trace["outcomes"][attempts]
            attempts+=1
            if success:
                state="completed"
                outcome="completed"
            elif attempts==3:
                state="failed"
                outcome="failed"
            else:
                outcome="retry"
                due=seconds+[30,60][attempts-1]
        steps.append({"outcome":outcome,"status":state,"attempts":attempts,
                      "receipts":int(state=="completed")})
    return steps

def assess(fixture,actual):
    results=[]
    for group,reference in (("projection",projection_reference),("delivery",delivery_reference)):
        returned=actual.get(group,[])
        for i,case in enumerate(fixture[group]):
            expected=reference(case)
            value=returned[i] if i<len(returned) else None
            row={"id":f"MODEL-{group}-{i:03d}","status":"PASS" if value==expected else "FAIL"}
            if value!=expected:
                row.update(input=case,expected=expected,actual=value)
            results.append(row)
        if len(returned)>len(fixture[group]):
            results.append({"id":f"MODEL-{group}-EXTRA","status":"FAIL"})
    return results

def run_models(root,php,env):
    fixture=plan()
    try:
        output=subprocess.run([php,str(root/"qa/foundation/model_fixture.php")],cwd=root,env=env,
                              input=json.dumps(fixture).encode(),stdout=subprocess.PIPE,
                              stderr=subprocess.DEVNULL,timeout=45,check=True)
        if len(output.stdout)>1024*1024:
            raise ValueError("Model response exceeds budget")
        results=assess(fixture,json.loads(output.stdout))
    except (OSError,ValueError,TypeError,subprocess.SubprocessError):
        return {"status":"BLOCKED","reason":"model_fixture_failed","seed":SEED}
    return {"status":"PASS" if all(r["status"]=="PASS" for r in results) else "FAIL",
            "seed":SEED,"results":results}
