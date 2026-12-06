"""Real CSRF-protected login; respect the anonymous 5/minute limit."""
import http.cookiejar
import json
import os
import re
import time
import urllib.parse
import urllib.request
from pathlib import Path

BASE = "http://127.0.0.1:8878"
ROOT = Path(__file__).resolve().parent
fixture = json.loads((ROOT / "http-fixture.json").read_text())
password = os.environ["LOAD_TEST_PASSWORD"]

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
    jar = http.cookiejar.CookieJar()
    opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
    with opener.open(BASE + "/login", timeout=15) as response:
        html = response.read().decode()
    token = re.search(r'name="_token"\s+value="([^"]+)"', html)
    if not token:
        raise RuntimeError("No CSRF token")
    body = urllib.parse.urlencode({"email": email, "password": password, "_token": token.group(1), **challenge(opener)}).encode()
    with opener.open(BASE + "/login", data=body, timeout=20) as response:
        if response.status != 200 or response.geturl() != BASE + "/dashboard":
            raise RuntimeError("Authentication failed")
        response.read()
    return {c.name: [c.value] for c in jar}

# 50 independent accounts and one viewer; one source IP, unchanged throttle.
sessions = []
for i, account in enumerate(fixture["accounts"]):
    if i and i % 5 == 0:
        time.sleep(61)
    sessions.append(login(account["email"]))
    print(f"Authenticated {i+1}/50", flush=True)
time.sleep(61)
viewer = login(fixture["viewer"])
path = ROOT / "http-sessions.json"
fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
with os.fdopen(fd, "w") as output:
    json.dump({"sessions": sessions, "viewer": viewer}, output)
