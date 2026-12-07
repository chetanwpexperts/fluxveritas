"""Chromium journeys. No external target or mail transport; evidence is check IDs only."""
import re
import secrets
import subprocess
import json
from urllib.parse import urlsplit
from playwright.sync_api import sync_playwright, expect

def local_url(url, base):
    u, b = urlsplit(url), urlsplit(base)
    return u.scheme == b.scheme and u.netloc == b.netloc and not u.username and not u.password

def run_browser(root, php, env, base):
    results = []
    stage = "initialization"
    def check(id, action):
        try:
            action()
            results.append({"id":id,"status":"PASS"})
        except Exception:
            results.append({"id":id,"status":"FAIL","reason":"browser_assertion_failed","stage":stage})
            raise
    ids = ["BROWSER-REGISTER","BROWSER-VERIFY-GATE","BROWSER-RESEND","BROWSER-SIGNED-LINK",
           "BROWSER-WORKSPACE","BROWSER-LOGOUT","BROWSER-MOBILE-LABELS"]
    try:
        with sync_playwright() as p:
            browser = p.chromium.launch(headless=True)
            context = browser.new_context(viewport={"width":1280,"height":900}, service_workers="block")
            context.route("**/*", lambda route: route.continue_() if local_url(route.request.url,base) else route.abort())
            page = context.new_page()
            page.set_default_timeout(8000)
            page.set_default_navigation_timeout(10000)
            email = "browser-"+secrets.token_hex(6)+"@example.test"
            password = secrets.token_urlsafe(24)
            def register():
                nonlocal stage
                stage = "static_challenge_script"
                response = page.request.get(base+"/js/form-challenge.js")
                if response.status != 200 or "javascript" not in response.headers.get("content-type",""):
                    raise AssertionError("Challenge JavaScript unavailable")
                stage = "registration_page"
                page.goto(base+"/register")
                stage = "registration_fields"
                for name,value in {"organization":"Browser QA","name":"Synthetic Owner","email":email,
                                   "password":password,"password_confirmation":password}.items():
                    page.locator(f'input[name="{name}"]').fill(value)
                stage = "accessible_challenge"
                page.get_by_role("button",name="Use accessible question").click()
                question=page.locator("[data-challenge-question]")
                expect(question).to_be_visible()
                match=re.search(r"(\d+)\s*\+\s*(\d+)",question.inner_text())
                if not match:
                    raise AssertionError("Unexpected accessible challenge")
                page.locator('input[name="challenge_answer"]').fill(str(sum(map(int,match.groups()))))
                # Challenge deliberately rejects submissions younger than two seconds.
                page.wait_for_timeout(2200)
                stage = "registration_submission"
                page.get_by_role("button",name="Create workspace").click()
                expect(page).to_have_url(base+"/email/verify")
            check(ids[0],register)
            stage = "verification_gate"
            def gate():
                page.goto(base+"/dashboard")
                expect(page).to_have_url(base+"/email/verify")
                expect(page.get_by_text("Not verified",exact=False)).to_be_visible()
            check(ids[1],gate)
            stage = "verification_resend"
            def resend():
                expect(page.locator('input[name="current_password"]')).to_have_value("")
                page.get_by_role("button",name="Send verification email").click()
                expect(page.get_by_role("status").filter(has_text="If verification is needed, a link has been sent.")).to_be_visible()
            check(ids[2],resend)
            stage = "signed_verification"
            def verify():
                # Generate a genuine framework-signed link in the isolated application.
                # Array mail is request-local, so this is not evidence of actual email delivery.
                output=subprocess.run([php,str(root/"qa/foundation/browser_link.php")],cwd=root,env=env,
                    input=json.dumps({"email":email}).encode(),stdout=subprocess.PIPE,
                    stderr=subprocess.DEVNULL,timeout=15,check=True)
                link=json.loads(output.stdout)["url"]
                if not local_url(link,base):
                    raise AssertionError("Unexpected verification host")
                page.goto(link)
                expect(page).to_have_url(base+"/account/security")
                expect(page.get_by_role("status").filter(has_text="Email verified.")).to_be_visible()
                expect(page.get_by_role("button",name="Send verification email")).to_have_count(0)
            check(ids[3],verify)
            stage = "workspace_navigation"
            def workspace():
                page.get_by_role("link",name="Return to workspace").click()
                expect(page).to_have_url(base+"/dashboard")
                expect(page.locator("main")).to_be_visible()
            check(ids[4],workspace)
            stage = "logout"
            def logout():
                page.get_by_role("button",name="Sign out",exact=True).click()
                expect(page).to_have_url(base+"/login")
                page.goto(base+"/dashboard")
                expect(page).to_have_url(base+"/login")
            check(ids[5],logout)
            stage = "mobile_accessibility"
            def mobile():
                page.set_viewport_size({"width":390,"height":844})
                page.goto(base+"/login")
                expect(page.get_by_role("heading",name="Sign in",exact=True)).to_be_visible()
                expect(page.get_by_label("Email",exact=True)).to_be_visible()
                expect(page.get_by_label("Password",exact=True)).to_be_visible()
                expect(page.get_by_role("button",name="Use accessible question")).to_be_visible()
                if page.evaluate("document.documentElement.scrollWidth > window.innerWidth + 1"):
                    raise AssertionError("Horizontal overflow")
            check(ids[6],mobile)
            context.close()
            browser.close()
    except Exception:
        pass
    completed={r["id"] for r in results}
    results.extend({"id":id,"status":"BLOCKED","reason":"journey_prerequisite_failed"} for id in ids if id not in completed)
    return {"status":"PASS" if all(r["status"]=="PASS" for r in results) else "FAIL","results":results}
