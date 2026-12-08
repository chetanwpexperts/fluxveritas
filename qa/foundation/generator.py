"""Deterministic bounded guest-access scenarios with explicit independent policy."""
from dataclasses import dataclass, asdict
import hashlib
import itertools
import random
import re

SEED = 6501
MAX_GENERATED = 60
# Reviewed policy, not inferred from the middleware under test. A removed auth
# middleware must not silently remove an expected denial scenario.
PRIVATE_ROUTES = {
    "/projects", "/members", "/mcp", "/workflows", "/rules",
    "/intelligence", "/assistant", "/reports", "/reports/export",
    "/dashboard/preferences", "/billing", "/conflicts", "/entities",
    "/executive", "/risk", "/learning", "/decisions", "/evidence",
    "/marketplace", "/agents",
}
# Explicit numeric route contracts; invalid segment should fail routing before auth.
NUMERIC_ROUTES = ("/projects/{id}", "/conflicts/{id}", "/entities/{id}",
                  "/workflows/{id}/diagram")
@dataclass(frozen=True)
class GeneratedScenario:
    id: str
    path: str
    expected_status: int
    expected_location: str | None = None
    method: str = "GET"
    accept: str = "text/html"
    category: str = "guest_access"
    route_template: str | None = None

def pairwise(factors, seed=SEED):
    """Greedy pair covering array over a bounded Cartesian product."""
    if not 2 <= len(factors) <= 6 or any(not 1 <= len(f) <= 8 for f in factors):
        raise ValueError("Invalid factor dimensions")
    size = 1
    for f in factors:
        size *= len(f)
    if size > 4096:
        raise ValueError("Combination budget exceeded")
    candidates = list(itertools.product(*(range(len(f)) for f in factors)))
    random.Random(seed).shuffle(candidates)
    def pairs(row):
        return {(i,row[i],j,row[j]) for i in range(len(row)) for j in range(i+1,len(row))}
    remaining = set().union(*(pairs(row) for row in candidates))
    chosen = []
    while remaining:
        row = max(candidates,key=lambda r:len(pairs(r)&remaining))
        remaining -= pairs(row)
        chosen.append(tuple(factors[i][v] for i,v in enumerate(row)))
        candidates.remove(row)
    return chosen

def generate(inventory, seed=SEED):
    actual = {r["uri"] for r in inventory["routes"] if r["method"]=="GET" and not r["domain"]}
    cases = []
    def add(path,status,location=None,accept="text/html",category="guest_access",template=None):
        key = repr((path,status,location,accept,category,template))
        cases.append(GeneratedScenario("GEN-"+hashlib.sha256(key.encode()).hexdigest()[:20],
                                      path,status,location,"GET",accept,category,template))
    # Do not silently drop contract routes that disappear. Missing routes fail
    # the independently defined expected guest denial instead of being ignored.
    for path in sorted(PRIVATE_ROUTES):
        add(path,302,"/login",template=path)
        add(path,401,accept="application/json",template=path)
    for template,segment,accept in pairwise((NUMERIC_ROUTES,("0","1","2147483647","not-a-number"),
                                             ("text/html","application/json")),seed):
        valid=segment.isascii() and segment.isdigit()
        add(template.replace("{id}",segment),302 if valid and accept=="text/html" else 401 if valid else 404,
            "/login" if valid and accept=="text/html" else None,accept,"route_boundary",template)
    if len(cases)>MAX_GENERATED or len({c.id for c in cases})!=len(cases):
        raise ValueError("Generated scenario budget or identity violated")
    return cases, {"seed":seed,"generated":len(cases),
                   "missing_policy_routes":sorted((PRIVATE_ROUTES|set(NUMERIC_ROUTES))-actual),
                   "policy":"reviewed_guest_contract_v1",
                   "scenarios":[asdict(c) for c in cases]}
