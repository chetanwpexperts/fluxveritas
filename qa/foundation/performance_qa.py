"""Bounded local concurrency smoke checks; no external target."""
import concurrent.futures
import http.client
import json
import math
import os
from pathlib import Path
import signal
import socket
import subprocess
import threading
import time
import sqlite3

def percentile(values,q):
    if not values or not 0<q<=1:
        raise ValueError("Invalid percentile")
    return sorted(values)[math.ceil(q*len(values))-1]

def burst(port,workers,count):
    if not 1<=workers<=4 or not workers<=count<=32:
        raise ValueError("Concurrency budget")
    barrier=threading.Barrier(workers)
    def worker(index):
        barrier.wait(timeout=10)
        samples=[]
        for _ in range(index,count,workers):
            started=time.monotonic()
            conn=http.client.HTTPConnection("127.0.0.1",port,timeout=5)
            try:
                conn.request("GET","/up",headers={"Accept":"application/json"})
                response=conn.getresponse()
                body=response.read(65537)
                ok=response.status==200 and len(body)<=65536
                samples.append((round((time.monotonic()-started)*1000,2),ok))
            finally:
                conn.close()
        return samples
    with concurrent.futures.ThreadPoolExecutor(max_workers=workers) as pool:
        samples=[sample for batch in pool.map(worker,range(workers)) for sample in batch]
    return samples

def check_batch(samples,count):
    times=[s[0] for s in samples]
    return {"status":"PASS" if len(samples)==count and all(s[1] for s in samples) and percentile(times,.95)<=3000 else "FAIL",
            "requests":len(samples),"successful":sum(s[1] for s in samples),
            "p50_ms":percentile(times,.5),"p95_ms":percentile(times,.95),"max_ms":max(times),
            "p95_budget_ms":3000}

def run_performance(root,php,env):
    results=[]
    # Separate server process group; actual multiple PHP workers, not a single-worker queue.
    server=None
    try:
        with socket.socket() as sock:
            sock.bind(("127.0.0.1",0))
            port=sock.getsockname()[1]
        child_env=dict(env,PHP_CLI_SERVER_WORKERS="4",APP_URL=f"http://127.0.0.1:{port}")
        server=subprocess.Popen([php,"-S",f"127.0.0.1:{port}","-t","public",str(root/"qa/foundation/browser_router.php")],
            cwd=root,env=child_env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,start_new_session=True)
        deadline=time.monotonic()+15
        while time.monotonic()<deadline:
            if server.poll() is not None:
                raise RuntimeError("Server exited")
            try:
                if burst(port,1,1)[0][1]:
                    break
            except (OSError,http.client.HTTPException):
                pass
            time.sleep(.25)
        else:
            raise RuntimeError("Server not ready")
        for workers,count in ((1,8),(2,16),(4,32)):
            results.append({"id":f"PERF-HEALTH-{workers}","concurrency":workers,**check_batch(burst(port,workers,count),count)})
        # Confirm actual worker processes exist, not merely concurrent client threads.
        children=Path(f"/proc/{server.pid}/task/{server.pid}/children").read_text().split()
        results.append({"id":"PERF-WORKER-POOL","status":"PASS" if len(children)>=4 else "FAIL","worker_count":len(children)})
        # Independently race two real SQLite connections against the existing unique event identity.
        db=env["DB_DATABASE"]
        with sqlite3.connect(db) as c:
            source=c.execute("SELECT id FROM webhook_sources ORDER BY id LIMIT 1").fetchone()[0]
        barrier=threading.Barrier(2)
        def writer(_):
            with sqlite3.connect(db,timeout=5) as c:
                c.execute("PRAGMA foreign_keys=ON")
                barrier.wait(timeout=5)
                try:
                    c.execute("INSERT INTO webhook_events(webhook_source_id,external_id,kind,occurred_at,created_at,updated_at) VALUES(?,?,?,?,?,?)",
                        (source,"qa-concurrent-identity","test.concurrent","2026-12-07 00:00:00","2026-12-07 00:00:00","2026-12-07 00:00:00"))
                    c.commit()
                    return "created"
                except sqlite3.IntegrityError:
                    c.rollback()
                    return "duplicate"
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            outcomes=list(pool.map(writer,range(2)))
        with sqlite3.connect(db) as c:
            count=c.execute("SELECT count(*) FROM webhook_events WHERE webhook_source_id=? AND external_id=?",(source,"qa-concurrent-identity")).fetchone()[0]
        results.append({"id":"PERF-CONCURRENT-IDENTITY","status":"PASS" if sorted(outcomes)==["created","duplicate"] and count==1 else "FAIL","outcomes":sorted(outcomes),"persisted":count})
    except (OSError,RuntimeError,ValueError,TypeError,IndexError,sqlite3.Error,http.client.HTTPException,threading.BrokenBarrierError):
        pass
    finally:
        if server is not None:
            try:
                os.killpg(server.pid,signal.SIGTERM)
            except ProcessLookupError:
                pass
            try:
                server.wait(timeout=5)
            except subprocess.TimeoutExpired:
                os.killpg(server.pid,signal.SIGKILL)
                server.wait()
    ids=["PERF-HEALTH-1","PERF-HEALTH-2","PERF-HEALTH-4","PERF-WORKER-POOL","PERF-CONCURRENT-IDENTITY"]
    done={r["id"] for r in results}
    results.extend({"id":id,"status":"BLOCKED","reason":"performance_prerequisite_failed"} for id in ids if id not in done)
    return {"status":"PASS" if all(r["status"]=="PASS" for r in results) else "FAIL","results":results}
