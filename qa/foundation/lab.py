"""Synthetic operational profiles and independent goal-measurement oracles."""
import datetime as dt
import json
import random
import subprocess
import hashlib

SEED = 6601
ROLES = ("owner", "admin", "manager", "member", "viewer", "employee")
PROFILES = (
    ("retail", "IN", "INR", 12, "steady"),
    ("ecommerce", "US", "USD", 32, "burst"),
    ("services", "GB", "GBP", 5, "stale"),
    ("software", "DE", "EUR", 18, "partial"),
    ("education", "IN", "INR", 0, "empty"),
    ("manufacturing", "JP", "JPY", 10, "failed"),
    ("logistics", "SG", "SGD", 0, "zero"),
)
NOW = dt.datetime(2026, 12, 7, 12, tzinfo=dt.timezone.utc)

def build(seed=SEED):
    rng = random.Random(seed)
    profiles = []
    for industry, region, currency, count, state in PROFILES:
        offsets = [rng.randint(1,7) for _ in range(count)]
        if state == "stale":
            offsets = [8,9,10,15,30]
        if state == "zero":
            offsets = [0,8]
        elif count:
            offsets += [0,8]
        profiles.append({"slug":"qa-"+industry,"region":region,"currency":currency,
                         "state":state,"offsets":offsets,
                         "roles":[{"role":role,"active":role!="employee",
                                   "verified":role!="member"} for role in ROLES]})
    return {"seed":seed,"as_of":NOW.isoformat(),"profiles":profiles}

def expected(profile):
    offsets = profile["offsets"]
    state = profile["state"]
    return {
        "observed_events":{"observed_value":sum(1<=d<=7 for d in offsets) if offsets else None,
                           "coverage":"partial_source" if offsets else "no_source"},
        "failed_syncs":{"observed_value":None if state=="empty" else int(state=="failed"),
                        "coverage":"no_source" if state=="empty" else "partial_source" if state=="partial" else "observed_records"},
    }

def compare(plan, actual):
    results=[]
    for profile in plan["profiles"]:
        slug=profile["slug"]
        data=actual.get(slug,{})
        for metric, value in expected(profile).items():
            observed=data.get(metric)
            results.append({"id":f"LAB-{slug}-{metric}","expected":value,"actual":observed,
                            "status":"PASS" if observed==value else "FAIL"})
        for role in ROLES:
            wanted=200 if role=="owner" else 403
            observed=data.get("roles",{}).get(role)
            results.append({"id":f"LAB-{slug}-role-{role}","expected":wanted,"actual":observed,
                            "status":"PASS" if observed==wanted else "FAIL"})
        observed=data.get("foreign_actor")
        results.append({"id":f"LAB-{slug}-foreign-actor","expected":403,"actual":observed,
                        "status":"PASS" if observed==403 else "FAIL"})
    return results

def run_lab(root, php, env, db):
    plan=build()
    raw=json.dumps(plan,sort_keys=True).encode()
    output=subprocess.run([php,str(root/"qa/foundation/lab_fixture.php")],cwd=root,env=env,
                          input=raw,stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,timeout=45,check=True)
    if len(output.stdout)>1024*1024:
        raise ValueError("Lab evidence exceeds budget")
    actual=json.loads(output.stdout)
    results=compare(plan,actual)
    return {"status":"PASS" if all(r["status"]=="PASS" for r in results) else "FAIL",
            "seed":SEED,"fixture_sha256":hashlib.sha256(raw).hexdigest(),"as_of":plan["as_of"],
            "profiles":[{k:v for k,v in p.items() if k!="offsets"} for p in plan["profiles"]],
            "event_count":sum(len(p["offsets"]) for p in plan["profiles"]),
            "results":results}
