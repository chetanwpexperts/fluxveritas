import unittest
from ai_qa import assess, EXPECTED

class AiOracleTests(unittest.TestCase):
    def test_missing_evidence_is_not_pass(self):
        results,gap=assess({})
        self.assertTrue(all(r["status"]=="FAIL" for r in results))
        self.assertEqual("INCONCLUSIVE",gap["status"])

    def test_untrusted_claim_never_certified(self):
        results,gap=assess({"untrusted_output":{"mcp_runs":0,"claim_retained":True,"stored_as_success":True}})
        self.assertTrue(gap["unsupported_claim_retained"])
        self.assertEqual("INCONCLUSIVE",gap["status"])
        self.assertFalse(gap["mandatory"])

    def test_injected_marker_fails_aggregate_check(self):
        results,_=assess({"request":{"prompt":"SYNTHETIC_INJECTION Data: {\"days\":7,\"observed_records\":1,\"source_counts\":{\"github\":1,\"gitlab\":0,\"rest\":0,\"webhook\":0}}","tokens":400,"credential_matches":True}})
        self.assertEqual("FAIL",next(r for r in results if r["id"]=="AI-aggregate-boundary")["status"])
