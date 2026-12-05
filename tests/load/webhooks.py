"""Loopback-only synthetic HTTP test. No third-party traffic or real credentials."""
import concurrent.futures
import hashlib
import hmac
import json
import math
import os
import sys
import time
import urllib.request
import urllib.error
import threading

BASE = "http://127.0.0.1:8766"
with open(sys.argv[1], encoding="utf-8") as f:
    fixtures = json.load(f)
jobs = []
for tenant in ("load-race-a", "load-race-b"):
    for i in range(20):
        jobs.append((tenant, fixtures[tenant][i % 2], "event-" + str(i)))
for i in range(20):
    jobs.append(("load-duplicate", fixtures["load-duplicate"][0], "same-event"))
# 60 requests total, matching the existing 60/minute anonymous rate limit.
barrier = threading.Barrier(20)
def send(job):
    tenant, source, event_id = job
    raw = json.dumps({"id": event_id, "kind": "load.test", "at": "2026-12-01T00:00:00Z"}).encode()
    stamp = str(int(time.time()))
    sig = hmac.new(source["secret"].encode(), stamp.encode() + b"." + raw, hashlib.sha256).hexdigest()
    req = urllib.request.Request(BASE + "/api/fluxconnect/webhooks/" + source["id"], data=raw,
        headers={"Content-Type": "application/json", "Accept": "application/json", "X-Flux-Timestamp": stamp, "X-Flux-Signature": sig})
    barrier.wait(timeout=30)
    start = time.monotonic()
    try:
        with urllib.request.urlopen(req, timeout=20) as res:
            code = res.status
            payload = json.load(res)
            if not payload.get("accepted") or payload.get("duplicate") != (code == 200):
                raise RuntimeError("Unexpected successful response")
    except urllib.error.HTTPError as exc:
        code = exc.code
    return tenant, code, (time.monotonic() - start) * 1000

start = time.monotonic()
with concurrent.futures.ThreadPoolExecutor(max_workers=20) as pool:
    results = list(pool.map(send, jobs))
elapsed = time.monotonic() - start
expected = {"load-race-a": {201:10,429:10}, "load-race-b": {201:10,429:10}, "load-duplicate": {201:1,200:19}}
ok = True
lines = ["| Scenario | HTTP counts | p95 ms |", "|---|---|---:|"]
for tenant, want in expected.items():
    subset = [(code, latency) for name, code, latency in results if name == tenant]
    counts = {code:sum(c == code for c,_ in subset) for code in set(c for c,_ in subset)}
    times = sorted(t for _,t in subset)
    lines.append(f"| {tenant} | {counts} | {times[math.ceil(len(times)*.95)-1]:.1f} |")
    ok = ok and counts == want
lines.append(f"\n60 requests, 20 concurrent clients, {elapsed:.2f} seconds, {60/elapsed:.1f} requests/sec (includes batch synchronization).")
report = "\n".join(lines)
print(report)
if os.getenv("GITHUB_STEP_SUMMARY"):
    with open(os.environ["GITHUB_STEP_SUMMARY"], "a", encoding="utf-8") as f:
        f.write(report + "\n")
sys.exit(0 if ok else 1)
