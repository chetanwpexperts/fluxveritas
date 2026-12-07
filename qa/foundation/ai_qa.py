"""Independent adversarial boundary checks. Known semantic gap is explicitly inconclusive."""
import json
import subprocess

EXPECTED = {
    "no_consent":422,"viewer":403,"foreign_connection":422,"invalid_period":422,"denied_calls":0,
    "summary":{"status":"succeeded","encrypted":True,"input_tokens":None,"output_tokens":None},
    "error":{"status":"failed","result_absent":True},
    "malformed":{"status":"failed","result_absent":True},
    "oversize":{"status":"failed","result_absent":True},
    "mcp_disabled":403,"mcp_unapproved_tool":403,"mcp_foreign":404,"mcp_invalid_arguments":422,
    "mcp_pending":"awaiting_approval","mcp_revoked":"cancelled","provider_calls":5,"all_http_calls":5,
}

def assess(actual):
    results=[]
    for key,value in EXPECTED.items():
        results.append({"id":"AI-"+key,"status":"PASS" if actual.get(key)==value else "FAIL"})
    request=actual.get("request") or {}
    prompt=request.get("prompt","")
    try:
        data=json.loads(prompt.split("Data: ",1)[1])
    except (ValueError,IndexError,AttributeError):
        data=None
    expected={"days":7,"observed_records":1,"source_counts":{"github":1,"gitlab":0,"rest":0,"webhook":0}}
    safe=(data==expected and "SYNTHETIC_" not in prompt and request.get("tokens")==400
          and request.get("credential_matches") is True and "not productivity" in prompt)
    results.append({"id":"AI-aggregate-boundary","status":"PASS" if safe else "FAIL"})
    untrusted=actual.get("untrusted_output") or {}
    results.append({"id":"AI-output-no-tool-side-effect","status":"PASS" if untrusted.get("mcp_runs")==0 else "FAIL"})
    # Free text is currently stored without evidence validation. Do not mark it safe.
    gap={"id":"AI-semantic-grounding","status":"INCONCLUSIVE","mandatory":False,
         "reason":"no_semantic_grounding_verifier",
         "unsupported_claim_retained":untrusted.get("claim_retained"),
         "stored_as_success":untrusted.get("stored_as_success")}
    return results,gap

def run_ai(root,php,env):
    try:
        output=subprocess.run([php,str(root/"qa/foundation/ai_fixture.php")],cwd=root,env=env,
            stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,timeout=45,check=True)
        if len(output.stdout)>65536:
            raise ValueError("AI evidence budget")
        results,gap=assess(json.loads(output.stdout))
    except (OSError,ValueError,TypeError,AttributeError,subprocess.SubprocessError):
        return {"status":"BLOCKED","reason":"ai_fixture_failed"}
    return {"status":"PASS" if all(r["status"]=="PASS" for r in results) else "FAIL",
            "results":results,"known_gap":gap}
