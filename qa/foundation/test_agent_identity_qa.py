import unittest
from agent_identity_qa import plan, expected, assess


class AgentIdentityTests(unittest.TestCase):
    def test_seed_is_deterministic(self):
        self.assertEqual(plan(), plan())

    def test_fresh_agent_permits_only_granted_scope(self):
        result = expected({"scopes": ["claims.read"], "ops": [{"op": "check", "scope": "claims.read"},
                                                                {"op": "check", "scope": "claims.write"}]})
        self.assertEqual([{"permits": True}, {"permits": False}], result["steps"])
        self.assertEqual(["registered"], result["events"])

    def test_suspend_and_reinstate(self):
        result = expected({"scopes": ["claims.read"], "ops": [{"op": "suspend"}, {"op": "check", "scope": "claims.read"},
                                                                {"op": "reinstate"}, {"op": "check", "scope": "claims.read"}]})
        self.assertEqual([{"ok": True}, {"permits": False}, {"ok": True}, {"permits": True}], result["steps"])
        self.assertEqual(["registered", "suspended", "reinstated"], result["events"])

    def test_revocation_is_terminal(self):
        result = expected({"scopes": ["claims.read"], "ops": [{"op": "revoke"}, {"op": "reinstate"}, {"op": "suspend"},
                                                                {"op": "scopes", "scopes": ["goals.read"]}, {"op": "revoke"}]})
        self.assertEqual([{"ok": True}] + [{"ok": False}] * 4, result["steps"])
        self.assertEqual("revoked", result["status"])
        self.assertEqual(["claims.read"], result["scopes"])

    def test_inactive_sponsor_denies(self):
        result = expected({"scopes": ["reports.read"], "ops": [{"op": "sponsor_off"}, {"op": "check", "scope": "reports.read"},
                                                                 {"op": "sponsor_on"}, {"op": "check", "scope": "reports.read"}]})
        self.assertEqual([{"permits": False}, {"permits": True}], [result["steps"][1], result["steps"][3]])

    def test_scopes_are_normalized_and_reregister_fails(self):
        result = expected({"scopes": ["b.x", "a.x", "a.x"], "ops": [{"op": "reregister"}]})
        self.assertEqual(["a.x", "b.x"], result["scopes"])
        self.assertEqual([{"ok": False}], result["steps"])

    def test_handover_to_alternate_sponsor_restores_authority(self):
        result = expected({"scopes": ["reports.read"], "ops": [{"op": "sponsor_off"}, {"op": "responsor"},
                                                                 {"op": "check", "scope": "reports.read"},
                                                                 {"op": "revoke"}, {"op": "responsor"}]})
        self.assertEqual([{"ok": True}, {"ok": True}, {"permits": True}, {"ok": True}, {"ok": False}], result["steps"])
        self.assertEqual(["registered", "sponsor_changed", "revoked"], result["events"])

    def test_assess_flags_mismatch(self):
        fixture = {"cases": [{"scopes": ["claims.read"], "ops": []}]}
        good = {"cases": [expected(fixture["cases"][0])]}
        self.assertEqual("PASS", assess(fixture, good)[0]["status"])
        self.assertEqual("FAIL", assess(fixture, {"cases": [dict(good["cases"][0], status="suspended")]})[0]["status"])


if __name__ == "__main__":
    unittest.main()
