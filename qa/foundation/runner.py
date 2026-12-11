"""Independent, standard-library QA executor. Never accepts an external target."""
from dataclasses import dataclass
from enum import Enum
import http.client
import json
import time
from pathlib import Path
import subprocess
import tempfile
import os
import secrets
import base64
import socket
import shutil
from contextlib import contextmanager
from discovery import discover
from generator import generate
from lab import run_lab

class Status(str, Enum):
    PASS = "PASS"
    FAIL = "FAIL"
    BLOCKED = "BLOCKED"
    NOT_TESTED = "NOT_TESTED"
    INCONCLUSIVE = "INCONCLUSIVE"

@dataclass(frozen=True)
class Scenario:
    id: str
    path: str
    expected_status: int
    expected_location: str | None = None

SCENARIOS = (
    Scenario("HTTP-001", "/up", 200),
    Scenario("AUTH-001", "/login", 200),
    Scenario("AUTH-002", "/register", 200),
    Scenario("AUTH-003", "/forgot-password", 200),
    Scenario("AUTH-004", "/dashboard", 302, "/login"),
    Scenario("AUTH-005", "/account/security", 302, "/login"),
    Scenario("AUTH-006", "/email/verify", 302, "/login"),
    Scenario("HTTP-002", "/qa-nonexistent-route", 404),
)
MAX_RESPONSE = 2 * 1024 * 1024

def request(port, path, *, method="GET", accept="text/html"):
    if not path.startswith("/") or path.startswith("//") or any(c in path for c in "\r\n"):
        raise ValueError("Invalid local request path")
    if method != "GET" or accept not in ("text/html", "application/json"):
        raise ValueError("Unsupported request contract")
    conn = http.client.HTTPConnection("127.0.0.1", port, timeout=5)
    try:
        conn.request(method, path, headers={"Accept": accept})
        response = conn.getresponse()
        body = response.read(MAX_RESPONSE + 1)
        if len(body) > MAX_RESPONSE:
            raise ValueError("Response exceeds QA budget")
        # Never retain bodies, cookies, headers or raw URLs in evidence.
        return response.status, response.getheader("Location")
    finally:
        conn.close()

def evaluate(scenario, port, base_url):
    start = time.monotonic()
    result = {"id": scenario.id, "expected_status": scenario.expected_status}
    try:
        status, location = request(port, scenario.path, method=getattr(scenario,"method","GET"),
                                   accept=getattr(scenario,"accept","text/html"))
        location_ok = scenario.expected_location is None or location in (
            scenario.expected_location, base_url + scenario.expected_location)
        result.update(status=Status.PASS.value if status == scenario.expected_status and location_ok
                      else Status.FAIL.value, actual_status=status, redirect_matches=location_ok)
    except (OSError, http.client.HTTPException, ValueError):
        result.update(status=Status.BLOCKED.value, reason="local_request_failed")
    result["elapsed_ms"] = round((time.monotonic() - start) * 1000)
    return result

def require_isolated_checkout(root):
    if os.environ.get("GITHUB_ACTIONS") != "true" or os.environ.get("OUTRAQ_QA_DISPOSABLE") != "1":
        raise RuntimeError("Integration runner requires the disposable CI job")
    if root != Path(os.environ["GITHUB_WORKSPACE"]).resolve():
        raise RuntimeError("Unexpected checkout")
    if any(root.glob(".env*")) and any(p.name != ".env.example" for p in root.glob(".env*")):
        raise RuntimeError("Refuse checkout containing environment files")
    if (root / "bootstrap/cache/config.php").exists():
        raise RuntimeError("Refuse cached application configuration")

@contextmanager
def isolated_app(root, *, inventory=None, laboratory=None, browser_context=None):
    require_isolated_checkout(root)
    with tempfile.TemporaryDirectory(prefix="outraq-qa-") as tmp:
        db = Path(tmp) / "qa.sqlite"
        db.touch(mode=0o600)
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        base_url = f"http://127.0.0.1:{port}"
        env = {"PATH": os.environ["PATH"], "HOME": tmp, "APP_ENV": "testing",
               "APP_DEBUG": "false", "APP_KEY": "base64:" + base64.b64encode(secrets.token_bytes(32)).decode(),
               "APP_URL": base_url, "DB_CONNECTION": "sqlite", "DB_DATABASE": str(db),
               "DB_URL": "", "CACHE_STORE": "database", "SESSION_DRIVER": "database",
               "SESSION_SECURE_COOKIE": "false", "MAIL_MAILER": "array",
               "QUEUE_CONNECTION": "sync", "BCRYPT_ROUNDS": "4", "PORTAL_REQUIRE_VERIFIED_EMAIL": "true",
               "LOG_CHANNEL": "stderr"}
        php = shutil.which("php", path=env["PATH"])
        if not php:
            raise RuntimeError("PHP unavailable")
        subprocess.run([php, "artisan", "migrate", "--force"], cwd=root, env=env,
                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, check=True, timeout=60)
        if inventory is not None:
            inventory.update(discover(root, php, env, db, SCENARIOS))
        if laboratory is not None:
            laboratory.update(run_lab(root, php, env, db))
        server = subprocess.Popen([php, "-S", f"127.0.0.1:{port}", "-t", "public", str(root / "qa/foundation/browser_router.php")],
                                  cwd=root, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        try:
            deadline = time.monotonic() + 15
            while time.monotonic() < deadline:
                if server.poll() is not None:
                    raise RuntimeError("Local server exited")
                try:
                    if request(port, "/up")[0] == 200:
                        break
                except (OSError, http.client.HTTPException):
                    pass
                time.sleep(.25)
            else:
                raise RuntimeError("Local server not ready")
            if browser_context is not None:
                browser_context.update({"root":root,"php":php,"env":env})
            yield port, base_url
        finally:
            server.terminate()
            try:
                server.wait(timeout=5)
            except subprocess.TimeoutExpired:
                server.kill()
                server.wait()

def main():
    root = Path(__file__).resolve().parents[2]
    results = []
    inventory = {"status": "BLOCKED"}
    generation = {"status": "BLOCKED"}
    planned = list(SCENARIOS)
    laboratory = {"status":"BLOCKED"}
    browser_report = {"status":"BLOCKED"}
    browser_context = {}
    api_report = {"status":"BLOCKED"}
    model_report = {"status":"BLOCKED"}
    business_report = {"status":"BLOCKED"}
    ai_report = {"status":"BLOCKED"}
    security_report = {"status":"BLOCKED"}
    performance_report = {"status":"BLOCKED"}
    chaos_report = {"status":"BLOCKED"}
    mutation_report = {"status":"BLOCKED"}
    reliability_report = {"status":"BLOCKED"}
    adjudication_report = {"status":"BLOCKED"}
    temporal_report = {"status":"BLOCKED"}
    explanation_report = {"status":"BLOCKED"}
    access_audit_report = {"status":"BLOCKED"}
    agent_identity_report = {"status":"BLOCKED"}
    ledger_report = {"status":"BLOCKED"}
    permission_guard_report = {"status":"BLOCKED"}
    try:
        with isolated_app(root, inventory=inventory, laboratory=laboratory, browser_context=browser_context) as (port, base):
            generated, metadata = generate(inventory)
            generation = {"status":"GENERATED", **metadata}
            planned.extend(generated)
            for scenario in planned:
                results.append(evaluate(scenario, port, base))
            from browser_qa import run_browser
            browser_report = run_browser(**browser_context, base=base)
            from api_qa import run_api
            api_report = run_api(**browser_context, port=port)
            from model_qa import run_models
            model_report = run_models(**browser_context)
            from business_qa import run_business
            business_report = run_business(**browser_context)
            from ai_qa import run_ai
            ai_report = run_ai(**browser_context)
            from security_qa import run_security
            security_report = run_security(**browser_context, base=base)
            from performance_qa import run_performance
            performance_report = run_performance(**browser_context)
            from chaos_qa import run_chaos
            chaos_report = run_chaos(**browser_context)
            from mutation_qa import run_mutations
            mutation_report = run_mutations(**browser_context)
            from reliability_qa import run_reliability
            reliability_report = run_reliability(**browser_context)
            from adjudication_qa import run_adjudication
            adjudication_report = run_adjudication(**browser_context)
            from temporal_qa import run_temporal
            temporal_report = run_temporal(**browser_context)
            from explanation_qa import run_explanation
            explanation_report = run_explanation(**browser_context)
            from access_audit_qa import run_access_audit
            access_audit_report = run_access_audit(**browser_context)
            from agent_identity_qa import run_agent_identity
            agent_identity_report = run_agent_identity(**browser_context)
            from ledger_qa import run_ledger
            ledger_report = run_ledger(**browser_context)
            from permission_guard_qa import run_permission_guard
            permission_guard_report = run_permission_guard(**browser_context)
    except (RuntimeError, OSError, KeyError, subprocess.SubprocessError, ValueError):
        completed = {r["id"] for r in results}
        results.extend({"id": s.id, "status": Status.BLOCKED.value, "reason": "isolated_environment_unavailable"}
                       for s in planned if s.id not in completed)
    report = {"schema_version": 1, "commit": os.environ.get("GITHUB_SHA", "unknown"),
              "environment": "disposable-ci-sqlite", "results": results,
              "counts": {status.value: sum(r["status"] == status.value for r in results) for status in Status}}
    report["inventory"] = inventory
    report["generation"] = generation
    report["laboratory"] = laboratory
    report["browser"] = browser_report
    report["api_database"] = api_report
    report["models"] = model_report
    report["business"] = business_report
    report["ai_adversarial"] = ai_report
    report["security"] = security_report
    report["performance"] = performance_report
    report["chaos"] = chaos_report
    report["mutation"] = mutation_report
    report["reliability"] = reliability_report
    report["adjudication"] = adjudication_report
    report["temporal"] = temporal_report
    report["explanation"] = explanation_report
    report["access_audit"] = access_audit_report
    report["agent_identity"] = agent_identity_report
    report["ledger"] = ledger_report
    report["permission_guard"] = permission_guard_report
    print(json.dumps(report, indent=2))
    return 0 if permission_guard_report["status"] == "PASS" and access_audit_report["status"] == "PASS" and ledger_report["status"] == "PASS" and agent_identity_report["status"] == "PASS" and explanation_report["status"] == "PASS" and temporal_report["status"] == "PASS" and adjudication_report["status"] == "PASS" and reliability_report["status"] == "PASS" and mutation_report["status"] == "PASS" and chaos_report["status"] == "PASS" and performance_report["status"] == "PASS" and security_report["status"] == "PASS" and ai_report["status"] == "PASS" and business_report["status"] == "PASS" and model_report["status"] == "PASS" and api_report["status"] == "PASS" and browser_report["status"] == "PASS" and laboratory["status"] == "PASS" and inventory["status"] == "DISCOVERED" and generation["status"] == "GENERATED" and not generation["missing_policy_routes"] and len(results) == len(planned) and all(r["status"] == Status.PASS.value for r in results) else 1

if __name__ == "__main__":
    raise SystemExit(main())
