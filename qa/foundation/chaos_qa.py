"""Actual process interruption and independently observed database recovery."""
import json
import os
from pathlib import Path
import selectors
import signal
import sqlite3
import subprocess
import time

def state(db,ids):
    with sqlite3.connect(Path(db).as_uri()+"?mode=ro",uri=True,timeout=5) as c:
        row=c.execute("SELECT status,attempts,error_code FROM business_event_deliveries WHERE id=?",(ids["delivery"],)).fetchone()
        receipts=c.execute("SELECT count(*) FROM business_event_receipts WHERE business_event_id=?",(ids["event"],)).fetchone()[0]
    return list(row)+[receipts] if row else None

def run_chaos(root,php,env):
    results=[]
    db=env["DB_DATABASE"]
    command=[php,str(root/"qa/foundation/chaos_fixture.php")]
    ids=["CHAOS-CRASH-ROLLBACK","CHAOS-RESTART","CHAOS-REPLAY","CHAOS-FAILURE-ROLLBACK",
         "CHAOS-RETRY-EARLY","CHAOS-RETRY-RECOVERY","CHAOS-EXHAUSTION","CHAOS-TERMINAL-REPLAY","CHAOS-UNKNOWN-VERSION"]
    def invoke(data):
        out=subprocess.run(command,cwd=root,env=env,input=json.dumps(data).encode(),
                           stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,timeout=10,check=True)
        return json.loads(out.stdout)
    def record(id,expected,actual):
        results.append({"id":id,"status":"PASS" if expected==actual else "FAIL","expected":expected,"actual":actual})
    def action(fixture,mode,seconds):
        return invoke({"mode":mode,"delivery":fixture["delivery"],"seconds":seconds})["outcome"]
    try:
        fixtures=invoke({"mode":"seed"})
        crash=fixtures["crash"]
        proc=subprocess.Popen(command,cwd=root,env=env,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.DEVNULL)
        marker=False
        started=time.monotonic()
        try:
            proc.stdin.write(json.dumps({"mode":"crash","delivery":crash["delivery"],"seconds":0}).encode())
            proc.stdin.close()
            with selectors.DefaultSelector() as sel:
                sel.register(proc.stdout,selectors.EVENT_READ)
                if sel.select(timeout=10):
                    marker=proc.stdout.readline()==b"RECEIPT_WRITTEN\n"
            if marker and proc.poll() is None:
                proc.kill()
            else:
                raise RuntimeError("Crash marker missing")
        finally:
            if proc.poll() is None:
                proc.kill()
            proc.wait(timeout=5)
            proc.stdout.close()
        record(ids[0],{"killed":True,"state":["pending",0,None,0]},
               {"killed":marker and proc.returncode==-signal.SIGKILL,"state":state(db,crash)})
        record(ids[1],["completed",["completed",1,None,1]],[action(crash,"success",0),state(db,crash)])
        record(ids[2],["skipped",["completed",1,None,1]],[action(crash,"success",300),state(db,crash)])
        retry=fixtures["retry"]
        record(ids[3],["retry",["pending",1,"consumer_failed",0]],[action(retry,"fail",0),state(db,retry)])
        record(ids[4],["skipped",["pending",1,"consumer_failed",0]],[action(retry,"success",29),state(db,retry)])
        record(ids[5],["completed",["completed",2,None,1]],[action(retry,"success",30),state(db,retry)])
        terminal=fixtures["terminal"]
        outcomes=[action(terminal,"fail",t) for t in (0,30,90)]
        record(ids[6],[["retry","retry","failed"],["failed",3,"consumer_failed",0]],[outcomes,state(db,terminal)])
        record(ids[7],["skipped",["failed",3,"consumer_failed",0]],[action(terminal,"success",300),state(db,terminal)])
        version=fixtures["version"]
        record(ids[8],["retry",["pending",1,"consumer_failed",0]],[action(version,"success",0),state(db,version)])
    except (OSError,RuntimeError,ValueError,KeyError,TypeError,sqlite3.Error,subprocess.SubprocessError):
        pass
    done={r["id"] for r in results}
    results.extend({"id":id,"status":"BLOCKED","reason":"recovery_prerequisite_failed"} for id in ids if id not in done)
    return {"status":"PASS" if all(r["status"]=="PASS" for r in results) else "FAIL","results":results}
