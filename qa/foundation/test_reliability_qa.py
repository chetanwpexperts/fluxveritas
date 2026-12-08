import unittest
from reliability_qa import plan, expected, assess


class ReliabilityTests(unittest.TestCase):
    def test_seed_is_deterministic(self):
        self.assertEqual(plan(), plan())

    def test_empty_links_is_insufficient_and_unknown(self):
        self.assertEqual({"coverage": "insufficient", "freshness": "unknown", "verification_state": "unknown"},
                          expected({"links": []}))

    def test_duplicate_link_does_not_inflate_coverage(self):
        case = {"links": [
            {"relationship": "supports", "age_days": 5},
            {"relationship": "supports", "age_days": 5, "duplicate_of": 0},
        ]}
        self.assertEqual("single_source", expected(case)["coverage"])

    def test_duplicate_of_a_duplicate_resolves_to_the_same_original_identity(self):
        # A chain (link 2 duplicates link 1, which itself duplicates link 0) must collapse
        # to a single distinct identity, at link 0's original age, not link 1's index.
        case = {"links": [
            {"relationship": "supports", "age_days": 93},
            {"relationship": "supports", "age_days": 93, "duplicate_of": 0},
            {"relationship": "supports", "age_days": 93, "duplicate_of": 1},
        ]}
        result = expected(case)
        self.assertEqual("single_source", result["coverage"])
        self.assertEqual("stale", result["freshness"])

    def test_two_distinct_supports_is_multi_source(self):
        case = {"links": [
            {"relationship": "supports", "age_days": 10},
            {"relationship": "supports", "age_days": 20},
        ]}
        self.assertEqual("multi_source", expected(case)["coverage"])

    def test_only_contradicting_evidence_is_insufficient_coverage(self):
        case = {"links": [{"relationship": "contradicts", "age_days": 1}]}
        self.assertEqual("insufficient", expected(case)["coverage"])

    def test_freshness_follows_most_recent_regardless_of_relationship(self):
        case = {"links": [
            {"relationship": "supports", "age_days": 90},
            {"relationship": "contradicts", "age_days": 1},
        ]}
        self.assertEqual("current", expected(case)["freshness"])

    def test_freshness_boundary(self):
        self.assertEqual("current", expected({"links": [{"relationship": "supports", "age_days": 30}]})["freshness"])
        self.assertEqual("stale", expected({"links": [{"relationship": "supports", "age_days": 31}]})["freshness"])

    def test_missing_outputs_fail(self):
        self.assertTrue(all(r["status"] == "FAIL" for r in assess(plan(), {})))


if __name__ == "__main__":
    unittest.main()
