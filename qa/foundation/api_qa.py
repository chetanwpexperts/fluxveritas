"""Independent signed webhook HTTP and storage checks against disposable SQLite."""
import hashlib
import hmac
import http.client
import json
import secrets
import sqlite3
import subprocess
import time
import uuid
from pathlib import Path

def signature(secret, timestamp, body):
    return hmac.new(secret.encode(),str(timestamp).encode()+b"."+body,hashlib.sha256).hexdigest()

def send(port, public_id, body, secret, timestamp, content_type="application/json", signed=True):
    conn=http.client.HTTPConnection("127.0.0.1",port,timeout=5)
    headers={"Content-Type":content_type,"Accept":"application/json"}
    if signed:
        headers.update({"X-Flux-Timestamp":str(timestamp),"X-Flux-Signature":signature(secret,timestamp,body)})
    try:
        conn.request("POST","/api/fluxconnect/webhooks/"+str(uuid.UUID(public_id)),body,headers)
        response=conn.getresponse()
        raw=response.read(65537)
        if len(raw)>65536:
            raise ValueError("API response exceeds budget")
        try:
            value=json.loads(raw)
        except ValueError:
            value=None
        return response.status,value
    finally:
        conn.close()

def snapshot(db):
    with sqlite3.connect(Path(db).as_uri()+"?mode=ro",uri=True) as conn:
        return conn.execute("SELECT webhook_source_id,external_id,kind,occurred_at FROM webhook_events ORDER BY webhook_source_id,external_id").fetchall()

def run_api(root,php,env,port):
    results=[]
    ids=["API-VALID","API-REPLAY","API-FOREIGN-SIGNATURE","API-STALE","API-UNSIGNED",
         "API-MALFORMED","API-MISSING-FIELD","API-CONTENT-TYPE","API-SIZE","API-OTHER-TENANT",
         "DB-UNIQUE","DB-FOREIGN-KEY","DB-ROLLBACK"]
    try:
        sources=[{"public_id":str(uuid.uuid4()),"secret":secrets.token_hex(32),"slug":slug}
                 for slug in ("qa-retail","qa-ecommerce")]
        fixture=subprocess.run([php,str(root/"qa/foundation/api_fixture.php")],cwd=root,env=env,
                               input=json.dumps(sources).encode(),stdout=subprocess.PIPE,
                               stderr=subprocess.DEVNULL,timeout=15,check=True)
        source_ids=json.loads(fixture.stdout)
        a,b=sources
        db=env["DB_DATABASE"]
        now=int(time.time())
        body=json.dumps({"event":{"id":"qa-event","type":"order.created","time":"2026-12-07T12:00:00+05:30"},
                         "private":"synthetic-not-for-storage"},separators=(",",":")).encode()
        expected_a=(source_ids[0],"qa-event","order.created","2026-12-07 06:30:00")
        expected_b=(source_ids[1],"qa-event","order.created","2026-12-07 06:30:00")
        def case(id,source,payload,status,rows,*,secret=None,ts=None,ctype="application/json",signed=True,duplicate=None):
            code,value=send(port,source["public_id"],payload,source["secret"] if secret is None else secret,
                            now if ts is None else ts,ctype,signed)
            storage_ok=snapshot(db)==sorted(rows)
            response_ok=duplicate is None or value=={"accepted":True,"duplicate":duplicate}
            results.append({"id":id,"status":"PASS" if code==status and storage_ok and response_ok else "FAIL",
                            "expected_http":status,"actual_http":code,"storage_matches":storage_ok,
                            "response_matches":response_ok})
        case(ids[0],a,body,201,[expected_a],duplicate=False)
        case(ids[1],a,body,200,[expected_a],duplicate=True)
        case(ids[2],b,body,401,[expected_a],secret=a["secret"])
        case(ids[3],a,body,401,[expected_a],ts=now-600)
        case(ids[4],a,body,401,[expected_a],signed=False)
        case(ids[5],a,b"{bad json",422,[expected_a])
        case(ids[6],a,b'{"event":{"id":"missing"}}',422,[expected_a])
        case(ids[7],a,body,415,[expected_a],ctype="text/plain")
        case(ids[8],a,b"x"*65537,413,[expected_a])
        case(ids[9],b,body,201,[expected_a,expected_b],duplicate=False)
        # Independently verify SQLite enforcement in a separate rollback-only transaction.
        with sqlite3.connect(db) as conn:
            conn.execute("PRAGMA foreign_keys=ON")
            sql="INSERT INTO webhook_events(webhook_source_id,external_id,kind,occurred_at,created_at,updated_at) VALUES(?,?,?,?,?,?)"
            values=expected_a+("2026-12-07 06:30:00",)*2
            for id,row in ((ids[10],values),(ids[11],(9223372036854775807,"orphan")+values[2:])):
                rejected=False
                try:
                    conn.execute(sql,row)
                except sqlite3.IntegrityError:
                    rejected=True
                finally:
                    conn.rollback()
                results.append({"id":id,"status":"PASS" if rejected and snapshot(db)==sorted([expected_a,expected_b]) else "FAIL"})
            conn.execute(sql,(source_ids[0],"rollback")+values[2:])
            conn.rollback()
        results.append({"id":ids[12],"status":"PASS" if snapshot(db)==sorted([expected_a,expected_b]) else "FAIL"})
    except (OSError,ValueError,KeyError,IndexError,TypeError,sqlite3.Error,subprocess.SubprocessError,http.client.HTTPException):
        pass
    completed={r["id"] for r in results}
    results.extend({"id":id,"status":"BLOCKED","reason":"api_or_database_prerequisite_failed"} for id in ids if id not in completed)
    return {"status":"PASS" if all(r["status"]=="PASS" for r in results) else "FAIL","results":results}
