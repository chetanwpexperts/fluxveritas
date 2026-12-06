"""Loopback-only security regression checks against disposable synthetic data."""
import http.cookiejar
from http.cookies import SimpleCookie
import json
import os
import re
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

BASE = "http://127.0.0.1:8877"
fixture = json.loads(Path("tests/security/fixture.json").read_text())
password = os.environ["RELEASE_TEST_PASSWORD"]
results = []

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

def client():
    jar = http.cookiejar.CookieJar()
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), NoRedirect()), jar

def request(opener, path, form=None, headers=None):
    assert path.startswith("/") and not path.startswith("//")
    data = None if form is None else urllib.parse.urlencode(form).encode()
    req = urllib.request.Request(BASE + path, data=data, headers=headers or {})
    try:
        response = opener.open(req, timeout=15)
    except urllib.error.HTTPError as exc:
        response = exc
    with response:
        return response.code, response.headers, response.read().decode("utf-8", errors="replace")

def verify(label, condition):
    results.append({"check": label, "pass": bool(condition)})
    print(("PASS " if condition else "FAIL ") + label, flush=True)

def token(body):
    match = re.search(r'name="_token"\s+value="([^"]+)"', body)
    if not match:
        raise RuntimeError("Expected CSRF form")
    return match.group(1)

def session_cookie(jar):
    return next((c for c in jar if c.name == "outraqhq-security-session"), None)

def challenge(opener):
    req = urllib.request.Request(BASE + "/form-challenge?purpose=login&mode=text", headers={"Accept": "application/json"})
    with opener.open(req, timeout=15) as response:
        data = json.load(response)
    question = re.fullmatch(r'What is (\d+) \+ (\d+)\?', data["question"])
    if not question:
        raise RuntimeError("Missing accessible security challenge")
    time.sleep(3)
    return {"challenge_id": data["id"], "challenge_answer": str(int(question.group(1)) + int(question.group(2)))}

def login(email):
    op, jar = client()
    status, headers, body = request(op, "/login")
    assert status == 200
    before = session_cookie(jar).value
    status, headers, body = request(op, "/login", {"email": email, "password": password, "_token": token(body), **challenge(op)})
    verify("Login succeeds: " + email, status == 302 and headers.get("Location") == BASE + "/dashboard")
    after = session_cookie(jar)
    verify("Session rotates at login: " + email, after is not None and before != after.value)
    return op, jar, before, headers

guest, _ = client()
status, h, body = request(guest, "/login")
verify("Login accessible", status == 200)
verify("Login is non-cacheable", "no-store" in h.get("Cache-Control", ""))
for name, value in {
    "X-Content-Type-Options": "nosniff", "X-Frame-Options": "DENY",
    "Referrer-Policy": "no-referrer",
    "Permissions-Policy": "camera=(), microphone=(), geolocation=()",
}.items():
    verify(name, h.get(name) == value)
csp = h.get("Content-Security-Policy", "")
for directive in ["default-src 'self'", "script-src 'self'", "style-src 'self'", "object-src 'none'", "base-uri 'self'", "form-action 'self'", "frame-ancestors 'none'"]:
    verify("CSP " + directive, directive in csp)
verify("CSP excludes unsafe inline and eval", "'unsafe-eval'" not in csp and "'unsafe-inline'" not in csp)
for path, expected in [("/", 200), ("/sitemap.xml", 404)]:
    code, headers, html = request(guest, path)
    verify("CSP on " + path, code == expected and "style-src 'self'" in headers.get("Content-Security-Policy", "") and "'unsafe-inline'" not in headers.get("Content-Security-Policy", ""))
verify("Anonymous private page redirect", request(guest, "/executive")[0] == 302)
for path in ["/.env", "/.git/config", "/composer.json", "/composer.lock", "/storage/logs/laravel.log", "/vendor/autoload.php", "/database/database.sqlite", "/tests/release/fixture.php"]:
    status, headers, body = request(guest, path)
    verify("Private file blocked: " + path, status in (403, 404) and "APP_KEY=" not in body and "DB_PASSWORD=" not in body)
owner, jar, before, login_headers = login("owner@release.example")
cookie = session_cookie(jar)
# Parse actual Set-Cookie headers with case-insensitive standard attributes.
parsed = SimpleCookie()
for header in login_headers.get_all("Set-Cookie", []):
    parsed.load(header)
session = parsed.get("outraqhq-security-session")
verify("Session cookie HttpOnly", session is not None and bool(session["httponly"]))
verify("Session cookie SameSite=Lax", session is not None and session["samesite"].lower() == "lax")
# HTTP transport is intentionally loopback-only; production Secure/HSTS needs HTTPS.
status, h, body = request(owner, "/executive")
verify("Owner executive data", status == 200 and "Synthetic backlog target" in body and "Foreign confidential" not in body)
verify("Authenticated private no-store", "private" in h.get("Cache-Control", "") and "no-store" in h.get("Cache-Control", ""))
verify("Integration credential not rendered", "synthetic-not-a-real-token" not in body)
verify("Missing CSRF rejected", request(owner, "/projects", {"name": "Security test must not persist"})[0] == 419)
verify("Invalid CSRF rejected", request(owner, "/projects", {"name": "Security test must not persist", "_token": "invalid"})[0] == 419)
# Old cookie alone must not authenticate after login rotation.
stale, _ = client()
verify("Pre-login session not authenticated", request(stale, "/executive", headers={"Cookie": "outraqhq-security-session=" + before})[0] == 302)
viewer, _, _, _ = login("viewer@release.example")
verify("Viewer cannot open executive", request(viewer, "/executive")[0] == 403)
verify("Viewer cannot open owner goal", request(viewer, "/goals/" + str(fixture["goal"]))[0] == 403)
foreign, _, _, _ = login("foreign@release.example")
for path in ["/projects/" + str(fixture["project"]), "/goals/" + str(fixture["goal"]), "/entities/" + str(fixture["entity"]), "/conflicts/" + str(fixture["entity"])]:
    verify("Foreign record blocked: " + path, request(foreign, path)[0] == 404)
# Authenticated session must not remain usable after logout.
old = cookie.value
status, h, body = request(owner, "/logout", {"_token": token(request(owner, "/dashboard")[2])})
verify("Logout succeeds", status == 302 and h.get("Location") == BASE + "/login")
verify("Logged-out session denied", request(owner, "/executive")[0] == 302)
replay, _ = client()
verify("Logged-out cookie replay denied", request(replay, "/executive", headers={"Cookie": "outraqhq-security-session=" + old})[0] == 302)
Path("tests/security/http-report.json").write_text(json.dumps(results, indent=2))
with open(os.environ["GITHUB_STEP_SUMMARY"], "a") as out:
    out.write("## HTTP security regression checks\n\n| Check | Result |\n|---|---|\n")
    for result in results:
        out.write("| " + result["check"] + " | " + ("PASS" if result["pass"] else "FAIL") + " |\n")
if not all(result["pass"] for result in results):
    raise SystemExit("Security regression failed")
