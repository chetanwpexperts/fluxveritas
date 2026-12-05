"""Fail on medium/high passive alerts; report low/informational without hiding them."""
import json
import os
from pathlib import Path
path = Path("tests/security/zap/zap.json")
if not path.is_file():
    raise SystemExit("ZAP report missing: scan did not complete")
report = json.loads(path.read_text())
alerts = [a for site in report.get("site", []) for a in site.get("alerts", [])]
if not report.get("site"):
    raise SystemExit("ZAP report contains no scanned site")
lines = ["## ZAP anonymous passive baseline", "", "| Risk | Rule | Finding |", "|---|---|---|"]
blocking = []
for a in alerts:
    risk = int(a["riskcode"])
    name = a.get("name", a.get("alert", "")).replace("|", "/")
    rule = str(a["pluginid"])
    lines.append(f"| {risk} | {rule} | {name} |")
    if risk >= 2:
        blocking.append(rule)
lines.append(f"\nMedium/high findings: {len(blocking)}. Low and informational findings require review.")
summary = "\n".join(lines)
print(summary)
with open(os.environ["GITHUB_STEP_SUMMARY"], "a") as out:
    out.write(summary + "\n")
if blocking:
    raise SystemExit("Blocking passive scan findings: " + ", ".join(blocking))
