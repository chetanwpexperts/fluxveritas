import unittest
from permission_guard_qa import plan, expected, assess


class PermissionGuardTests(unittest.TestCase):
    def test_seed_is_deterministic(self):
        self.assertEqual(plan(), plan())

    def test_owner_can_manage_secrets_when_active(self):
        self.assertEqual({"decision": True}, expected({"role": "owner", "permission": "secrets.manage", "is_active": True}))

    def test_admin_cannot_manage_secrets(self):
        self.assertEqual({"decision": False}, expected({"role": "admin", "permission": "secrets.manage", "is_active": True}))

    def test_inactive_user_always_denied(self):
        self.assertEqual({"decision": False}, expected({"role": "owner", "permission": "secrets.manage", "is_active": False}))

    def test_unknown_role_has_no_grants(self):
        self.assertEqual({"decision": False}, expected({"role": "nonexistent_role", "permission": "analytics.read", "is_active": True}))

    def test_unknown_permission_is_never_granted(self):
        self.assertEqual({"decision": False}, expected({"role": "owner", "permission": "unknown.permission", "is_active": True}))

    def test_missing_outputs_fail(self):
        self.assertTrue(all(r["status"] == "FAIL" for r in assess(plan(), {})))


if __name__ == "__main__":
    unittest.main()
