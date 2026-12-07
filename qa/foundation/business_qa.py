"""Independent integer-money and evidence-aware business assessment contracts."""
import itertools
import json
import random
import subprocess

SEED = 7001

def plan():
    rng = random.Random(SEED)
    money = [{"cost": c, "benefit": b} for c,b in itertools.product(
        (0,1,99,100,999999999,1000000000), repeat=2)]
    money += [{"cost":rng.randrange(1000000001),"benefit":rng.randrange(1000000001)} for _ in range(64)]
    goals = [{"direction":d,"target":t,"observed":v,"coverage":c,"due":due}
             for d,t,(v,c),due in itertools.product(
                 ("at_most","at_least"),(0,1,1000000),
                 [(None,"no_source")]+[(v,c) for v,c in itertools.product(
                     (0,1,2,1000000),("partial_source","observed_records"))],
                 ("2026-12-06","2026-12-07","2026-12-08"))]
    return {"money":money,"goals":goals}

def expected_goal(case):
    observed=case["observed"]
    if observed is None:
        return "unknown"
    gap=case["target"]-observed if case["direction"]=="at_least" else observed-case["target"]
    if gap<=0:
        return "target_met" if case["coverage"]=="observed_records" else "unverified_target"
    return "past_due" if case["due"]<"2026-12-07" else "below_target"

def assess(fixture, actual):
    results=[]
    for group in ("money","goals"):
        values=actual.get(group,[])
        for i,case in enumerate(fixture[group]):
            if group=="money":
                expected={"cost_minor":case["cost"],"benefit_minor":case["benefit"],
                          "net_minor":case["benefit"]-case["cost"],"unknown_baseline_preserved":True}
            else:
                expected=expected_goal(case)
            value=values[i] if i<len(values) else None
            row={"id":f"BUSINESS-{group}-{i:03d}","status":"PASS" if value==expected else "FAIL"}
            if value!=expected:
                row.update(input=case,expected=expected,actual=value)
            results.append(row)
        if len(values)>len(fixture[group]):
            results.append({"id":f"BUSINESS-{group}-EXTRA","status":"FAIL"})
    return results

def run_business(root,php,env):
    fixture=plan()
    try:
        output=subprocess.run([php,str(root/"qa/foundation/business_fixture.php")],cwd=root,env=env,
                              input=json.dumps(fixture).encode(),stdout=subprocess.PIPE,
                              stderr=subprocess.DEVNULL,timeout=30,check=True)
        if len(output.stdout)>1024*1024:
            raise ValueError("Business response exceeds budget")
        results=assess(fixture,json.loads(output.stdout))
    except (OSError,ValueError,TypeError,AttributeError,subprocess.SubprocessError):
        return {"status":"BLOCKED","reason":"business_fixture_failed","seed":SEED}
    return {"status":"PASS" if all(r["status"]=="PASS" for r in results) else "FAIL",
            "seed":SEED,"results":results}
