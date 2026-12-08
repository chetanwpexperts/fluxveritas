import unittest
from access_audit_qa import plan, expected, assess


class AccessAuditTests(unittest.TestCase):
    def test_seed_is_deterministic(self):
        self.assertEqual(plan(), plan())

    def test_valid_record_is_logged(self):
        case = {"records": [{"permission": "members.manage", "decision": "allowed"}], "limit": 10}
        result = expected(case)
        self.assertEqual([{"ok": True, "permission": "members.manage", "decision": "allowed"}], result["records"])
        self.assertEqual(1, result["total_count"])
        self.assertEqual(["allowed"], result["limited_decisions"])

    def test_invalid_permission_decision_and_reason_are_rejected(self):
        self.assertEqual([{"ok": False}], expected({"records": [{"permission": "Invalid", "decision": "allowed"}], "limit": 10})["records"])
        self.assertEqual([{"ok": False}], expected({"records": [{"permission": "a.b", "decision": "maybe"}], "limit": 10})["records"])
        self.assertEqual([{"ok": False}], expected({"records": [{"permission": "a.b", "decision": "allowed", "reason": "x" * 1001}], "limit": 10})["records"])

    def test_identical_repeated_records_are_each_logged(self):
        case = {"records": [{"permission": "a.b", "decision": "allowed"}, {"permission": "a.b", "decision": "allowed"}], "limit": 10}
        result = expected(case)
        self.assertEqual(2, result["total_count"])
        self.assertEqual(["allowed", "allowed"], result["limited_decisions"])

    def test_limit_returns_newest_first(self):
        case = {"records": [{"permission": "a.b", "decision": "allowed"}, {"permission": "a.b", "decision": "denied"},
                             {"permission": "a.b", "decision": "allowed"}], "limit": 2}
        result = expected(case)
        self.assertEqual(3, result["total_count"])
        self.assertEqual(2, result["limited_count"])
        self.assertEqual(["allowed", "denied"], result["limited_decisions"])

    def test_missing_outputs_fail(self):
        self.assertTrue(all(r["status"] == "FAIL" for r in assess(plan(), {})))


if __name__ == "__main__":
    unittest.main()
