import unittest
from temporal_qa import plan, expected, assess, ts


class TemporalTests(unittest.TestCase):
    def test_seed_is_deterministic(self):
        self.assertEqual(plan(), plan())

    def test_before_creation_did_not_exist(self):
        case = {"created_at": ts(0), "events": [], "queries": [ts(-1)]}
        self.assertEqual({"queries": [{"existed": False}]}, expected(case))

    def test_no_events_is_current_statement_and_insufficient(self):
        case = {"created_at": ts(0), "events": [], "queries": [ts(5)]}
        result = expected(case)["queries"][0]
        self.assertTrue(result["existed"])
        self.assertEqual(1, result["version_in_effect"])
        self.assertEqual("Statement v1.", result["statement"])
        self.assertEqual("insufficient", result["evidence_state"])
        self.assertEqual("unknown", result["freshness"])

    def test_revision_boundary_is_strict(self):
        case = {"created_at": ts(0), "events": [{"op": "revise", "version": 1, "at": ts(10)}],
                "queries": [ts(9), ts(10), ts(11)]}
        results = expected(case)["queries"]
        self.assertEqual(1, results[0]["version_in_effect"])
        self.assertEqual(2, results[1]["version_in_effect"])  # asOf == changed_at: new version already in effect
        self.assertEqual(2, results[2]["version_in_effect"])

    def test_evidence_only_counted_once_linked(self):
        case = {"created_at": ts(0), "events": [{"op": "link", "relationship": "supports", "at": ts(10)}],
                "queries": [ts(5), ts(10), ts(15)]}
        results = expected(case)["queries"]
        self.assertEqual("insufficient", results[0]["evidence_state"])
        self.assertEqual("supported", results[1]["evidence_state"])
        self.assertEqual("supported", results[2]["evidence_state"])

    def test_contested_when_both_relationships_present(self):
        case = {"created_at": ts(0), "events": [
            {"op": "link", "relationship": "supports", "at": ts(1)},
            {"op": "link", "relationship": "contradicts", "at": ts(2)},
        ], "queries": [ts(5)]}
        self.assertEqual("contested", expected(case)["queries"][0]["evidence_state"])

    def test_freshness_window_boundary(self):
        case = {"created_at": ts(0), "events": [{"op": "link", "relationship": "supports", "at": ts(0)}],
                "queries": [ts(30), ts(31)]}
        results = expected(case)["queries"]
        self.assertEqual("current", results[0]["freshness"])
        self.assertEqual("stale", results[1]["freshness"])

    def test_missing_outputs_fail(self):
        self.assertTrue(all(r["status"] == "FAIL" for r in assess(plan(), {})))


if __name__ == "__main__":
    unittest.main()
