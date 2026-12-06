"""Real CSRF-protected login; respect the anonymous 5/minute limit."""
import http.cookiejar
import http.client
from concurrent.futures import ThreadPoolExecutor
from functools import partial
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

class BoundHTTPHandler(urllib.request.HTTPHandler):
    def __init__(self, source_ip):
        super().__init__()
        self.source_ip = source_ip

    def http_open(self, req):
        return self.do_open(partial(http.client.HTTPConnection, source_address=(self.source_ip, 0)), req)


def login(email, source_ip):
    jar = http.cookiejar.CookieJar()
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), BoundHTTPHandler(source_ip), urllib.request.HTTPCookieProcessor(jar))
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

# Distinct real loopback TCP source addresses, not forwarded/spoofed headers.
# Each source performs at most five logins; the production throttle remains enabled.
# Keep requests sequential within each source and bound concurrent preparation.
accounts = fixture["accounts"]
if len(accounts) != 50:
    raise RuntimeError("Expected exactly 50 synthetic owner accounts")

def login_batch(batch):
    source_ip = f"127.0.0.{batch + 2}"
    return [login(a["email"], source_ip) for a in accounts[batch*5:(batch+1)*5]]

with ThreadPoolExecutor(max_workers=4) as pool:
    sessions = [session for batch in pool.map(login_batch, range(10)) for session in batch]
viewer = login(fixture["viewer"], "127.0.0.12")
print(f"Authenticated {len(sessions)} owners and one viewer", flush=True)
path = ROOT / "http-sessions.json"
fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
with os.fdopen(fd, "w") as output:
    json.dump({"sessions": sessions, "viewer": viewer}, output)
