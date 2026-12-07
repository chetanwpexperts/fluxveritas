"""Real local authenticated HTTP authorization and storage invariants."""
import json
import sqlite3
import subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
from browser_qa import local_url
import re
import time

def read_state(db):
    with sqlite3.connect(Path(db).as_uri()+"?mode=ro",uri=True) as c:
        return [c.execute(sql).fetchall() for sql in (
            "SELECT id,organization_id,role,is_active FROM users ORDER BY id",
            "SELECT id,organization_id,status FROM business_goals ORDER BY id",
            "SELECT id,organization_id,action,subject_id FROM membership_audits ORDER BY id")]

def run_security(root,php,env,base):
    results=[]
    ids=["SEC-OWNER-LOGIN","SEC-OWN-GOAL","SEC-FOREIGN-GOAL","SEC-FOREIGN-ARCHIVE",
         "SEC-FOREIGN-MEMBER","SEC-SELF-UPDATE","SEC-OWNER-ROLE-INVALID","SEC-CSRF",
         "SEC-HEADERS","SEC-VIEWER-LOGIN","SEC-VIEWER-GOALS","SEC-VIEWER-MUTATION",
         "SEC-ADMIN-LOGIN","SEC-ADMIN-PROMOTION","SEC-SESSION-ISOLATION"]
    stage="fixture"
    detail="setup"
    diagnostics={}
    def record(id,ok):
        results.append({"id":id,"status":"PASS" if ok else "FAIL"})
    try:
        output=subprocess.run([php,str(root/"qa/foundation/security_fixture.php")],cwd=root,env=env,
            stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,timeout=15,check=True)
        fixture=json.loads(output.stdout)
        before=read_state(env["DB_DATABASE"])
        # Earlier webhook requests share the anonymous IP throttle key with login.
        # Let the real one-minute window expire; never clear cache or alter limits.
        time.sleep(61)
        with sync_playwright() as p:
            browser=p.chromium.launch(headless=True)
            contexts=[]
            def login(role,id):
                nonlocal stage, detail
                stage=id
                detail="context"
                c=browser.new_context(service_workers="block")
                contexts.append(c)
                c.route("**/*",lambda r:r.continue_() if local_url(r.request.url,base) else r.abort())
                page=c.new_page()
                page.set_default_timeout(8000)
                detail="login_page"
                response=page.goto(base+"/login",timeout=10000)
                diagnostics["login_http"]=response.status if response else None
                detail="fill_credentials"
                page.locator('input[name="email"]').fill(fixture[role]["email"])
                page.locator('input[name="password"]').fill(fixture[role]["password"])
                detail="accessible_challenge"
                page.get_by_role("button",name="Use accessible question").click()
                question=page.locator("[data-challenge-question]")
                expect(question).to_be_visible()
                match=re.search(r"(\d+)\s*\+\s*(\d+)",question.inner_text())
                if not match:
                    raise AssertionError("Challenge contract")
                page.locator('input[name="challenge_answer"]').fill(str(sum(map(int,match.groups()))))
                page.wait_for_timeout(2200)
                detail="submit_login"
                with page.expect_response(lambda response: response.request.method=="POST" and response.url==base+"/login") as submitted:
                    page.get_by_role("button",name="Sign in",exact=True).click()
                diagnostics["submit_http"]=submitted.value.status
                detail="dashboard_navigation"
                diagnostics["destination"]=next((name for name in ("/login","/dashboard","/email/verify") if page.url==base+name),"other")
                diagnostics["validation_alert"]=page.get_by_role("alert").count()>0
                expect(page).to_have_url(base+"/dashboard")
                detail="csrf_token"
                token=page.locator('form[action$="/logout"] input[name="_token"]').input_value()
                record(id,True)
                return c,page,token
            def get(c,path):
                return c.request.get(base+path,headers={"Accept":"application/json"},max_redirects=0,timeout=8000)
            def post(c,path,data,token=None):
                headers={"Accept":"application/json"}
                if token is not None:
                    headers["X-CSRF-TOKEN"]=token
                return c.request.post(base+path,data=data,headers=headers,max_redirects=0,timeout=8000)
            def denied(id,c,path,data,token,status):
                nonlocal stage
                stage=id
                response=post(c,path,data,token)
                record(id,response.status==status and read_state(env["DB_DATABASE"])==before)
            c,page,token=login("owner",ids[0])
            own=fixture["own_goal"];foreign=fixture["foreign_goal"]
            stage=ids[1]
            response=get(c,f"/goals/{own}")
            record(ids[1],response.status==200 and "SECURITY-QA-OWN" in response.text() and "SECURITY-QA-FOREIGN" not in response.text())
            stage=ids[2]
            response=get(c,f"/goals/{foreign}")
            record(ids[2],response.status==404 and "SECURITY-QA-FOREIGN" not in response.text())
            denied(ids[3],c,f"/goals/{foreign}/archive",{},token,404)
            denied(ids[4],c,f'/members/{fixture["foreign_member"]}/update',{"role":"manager","active":True},token,404)
            denied(ids[5],c,f'/members/{fixture["owner"]["id"]}/update',{"role":"viewer","active":True},token,403)
            denied(ids[6],c,f'/members/{fixture["viewer"]["id"]}/update',{"role":"owner","active":True},token,422)
            denied(ids[7],c,f"/goals/{own}/archive",{},None,419)
            stage=ids[8]
            h=get(c,f"/goals/{own}").headers
            record(ids[8],h.get("x-frame-options")=="DENY" and h.get("x-content-type-options")=="nosniff"
                   and "frame-ancestors 'none'" in h.get("content-security-policy","")
                   and "no-store" in h.get("cache-control","") and h.get("referrer-policy")=="no-referrer")
            v,vpage,vt=login("viewer",ids[9])
            stage=ids[10]
            record(ids[10],get(v,f"/goals/{own}").status==403)
            denied(ids[11],v,f"/goals/{own}/archive",{},vt,403)
            a,apage,at=login("admin",ids[12])
            denied(ids[13],a,f'/members/{fixture["viewer"]["id"]}/update',{"role":"admin","active":True},at,403)
            stage=ids[14]
            vpage.get_by_role("button",name="Sign out",exact=True).click()
            record(ids[14],get(v,f"/goals/{own}").status==401 and get(c,f"/goals/{own}").status==200
                   and read_state(env["DB_DATABASE"])==before)
            for context in contexts:
                context.close()
            browser.close()
    except Exception as exc:
        if stage in ids and stage not in {r["id"] for r in results}:
            results.append({"id":stage,"status":"FAIL","reason":"security_scenario_failed","step":detail,"exception_type":type(exc).__name__,"diagnostics":diagnostics})
    done={r["id"] for r in results}
    results.extend({"id":id,"status":"BLOCKED","reason":"security_prerequisite_failed"} for id in ids if id not in done)
    return {"status":"PASS" if all(r["status"]=="PASS" for r in results) else "FAIL","results":results}
