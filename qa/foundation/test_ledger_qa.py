import unittest
from ledger_qa import plan, expected, assess

READ = {"op": "attempt", "scope": "claims.read", "principal": False}


class LedgerTests(unittest.TestCase):
    def test_seed_is_deterministic(self):
        self.assertEqual(plan(), plan())

    def test_allowed_and_scope_denial(self):
        result = expected({"ops": [READ, {"op": "attempt", "scope": "claims.write", "principal": True}], "tamper": None})
        self.assertEqual([{"decision": "allowed", "reason": None},
                          {"decision": "denied", "reason": "scope_not_granted"}], result["steps"])
        self.assertEqual({"valid": True, "entries": 2, "first_invalid_sequence": None}, result["verify"])

    def test_precedence(self):
        ops = [{"op": "principal_off"}, {"op": "attempt", "scope": "claims.write", "principal": True},
               {"op": "sponsor_off"}, {"op": "attempt", "scope": "claims.write", "principal": True},
               {"op": "suspend"}, READ, {"op": "revoke"}, READ, {"op": "ghost", "scope": "claims.read"}]
        reasons = [s["reason"] for s in expected({"ops": ops, "tamper": None})["steps"] if "reason" in s]
        self.assertEqual(["principal_inactive", "sponsor_inactive", "agent_suspended", "agent_revoked", "unknown_agent"], reasons)

    def test_principal_only_matters_when_given(self):
        result = expected({"ops": [{"op": "principal_off"}, READ], "tamper": None})
        self.assertEqual("allowed", result["steps"][1]["decision"])

    def test_tamper_outcomes(self):
        ops = [READ] * 3
        self.assertEqual({"valid": False, "entries": 2, "first_invalid_sequence": 2},
                         expected({"ops": ops, "tamper": {"kind": "edit", "at": 2}})["verify"])
        self.assertEqual({"valid": False, "entries": 1, "first_invalid_sequence": 1},
                         expected({"ops": ops, "tamper": {"kind": "delete", "at": 1}})["verify"])
        self.assertEqual({"valid": True, "entries": 2, "first_invalid_sequence": None},
                         expected({"ops": ops, "tamper": {"kind": "delete", "at": 3}})["verify"])

    def test_assess_flags_mismatch(self):
        fixture = {"cases": [{"ops": [READ], "tamper": None}]}
        good = {"cases": [expected(fixture["cases"][0])]}
        self.assertEqual("PASS", assess(fixture, good)[0]["status"])
        bad = {"cases": [{"steps": good["cases"][0]["steps"], "verify": {"valid": False}}]}
        self.assertEqual("FAIL", assess(fixture, bad)[0]["status"])


if __name__ == "__main__":
    unittest.main()
