import unittest
from unittest.mock import patch
from pathlib import Path
import tempfile
from runner import Scenario, evaluate, require_isolated_checkout, Status, SCENARIOS

class RunnerTests(unittest.TestCase):
    def test_scenario_ids_unique(self):
        self.assertEqual(len(SCENARIOS), len({s.id for s in SCENARIOS}))

    @patch("runner.request", return_value=(302, "http://127.0.0.1:1234/login"))
    def test_expected_redirect(self, request):
        self.assertEqual(Status.PASS.value, evaluate(Scenario("A","/dashboard",302,"/login"),1234,"http://127.0.0.1:1234")["status"])

    @patch("runner.request", return_value=(302, "https://example.test/login"))
    def test_external_redirect_fails_without_following(self, request):
        self.assertEqual(Status.FAIL.value, evaluate(Scenario("A","/dashboard",302,"/login"),1234,"http://127.0.0.1:1234")["status"])

    @patch("runner.request", side_effect=OSError("secret must never enter evidence"))
    def test_blocked_is_not_pass_and_error_redacted(self, request):
        result = evaluate(Scenario("A","/up",200),1234,"http://127.0.0.1:1234")
        self.assertEqual(Status.BLOCKED.value, result["status"])
        self.assertNotIn("secret", str(result))

    def test_non_ci_rejected(self):
        with patch.dict("os.environ", {}, clear=True):
            with self.assertRaises(RuntimeError):
                require_isolated_checkout(Path("/tmp"))

    def test_environment_file_and_cached_config_rejected(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp).resolve()
            with patch.dict("os.environ", {"GITHUB_ACTIONS":"true","OUTRAQ_QA_DISPOSABLE":"1","GITHUB_WORKSPACE":str(root)}, clear=True):
                (root / ".env").touch()
                with self.assertRaises(RuntimeError):
                    require_isolated_checkout(root)
                (root / ".env").unlink()
                (root / "bootstrap/cache").mkdir(parents=True)
                (root / "bootstrap/cache/config.php").touch()
                with self.assertRaises(RuntimeError):
                    require_isolated_checkout(root)

if __name__ == "__main__":
    unittest.main()
