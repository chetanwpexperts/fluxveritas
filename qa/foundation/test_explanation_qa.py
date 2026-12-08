import unittest
from explanation_qa import plan, expected, assess, _claim, _reliability


class ExplanationTests(unittest.TestCase):
    def test_seed_is_deterministic(self):
        self.assertEqual(plan(), plan())

    def test_narrative_insufficient_with_no_evidence(self):
        case = {"claim": _claim("c", "S.", "open", "insufficient", {"supports": 0, "contradicts": 0, "insufficient": 0}),
                "links": [], "reliability": _reliability("insufficient", "unknown", "unknown"), "adjudication": None}
        result = expected(case)
        self.assertEqual(
            "This claim is currently insufficient: 0 piece(s) of evidence support it, 0 contradict it, and 0 are marked insufficient. "
            "Evidence coverage is insufficient, freshness is unknown, and this claim has no evidence attached yet to verify.",
            result["narrative"],
        )
        self.assertIsNone(result["adjudication"])

    def test_narrative_contested_without_adjudication(self):
        case = {"claim": _claim("c", "S.", "open", "contested", {"supports": 1, "contradicts": 1, "insufficient": 0}),
                "links": [], "reliability": _reliability("single_source", "current", "not_independently_verified"), "adjudication": None}
        self.assertTrue(expected(case)["narrative"].endswith("This contradiction has not yet been resolved by a human reviewer."))

    def test_narrative_contested_with_adjudication(self):
        adjudication = {"resolution": "contradicted", "rationale": "Confirmed by audit.", "resolved_at": "2026-01-01 00:00:00"}
        case = {"claim": _claim("c", "S.", "open", "contested", {"supports": 1, "contradicts": 1, "insufficient": 0}),
                "links": [], "reliability": _reliability("multi_source", "current", "not_independently_verified"), "adjudication": adjudication}
        self.assertTrue(expected(case)["narrative"].endswith('A human reviewer resolved this as "contradicted": Confirmed by audit.'))

    def test_supported_claim_has_no_adjudication_sentence(self):
        case = {"claim": _claim("c", "S.", "open", "supported", {"supports": 2, "contradicts": 0, "insufficient": 0}),
                "links": [], "reliability": _reliability("multi_source", "current", "not_independently_verified"), "adjudication": None}
        narrative = expected(case)["narrative"]
        self.assertNotIn("human reviewer", narrative)
        self.assertNotIn("contradiction", narrative)

    def test_evidence_mapping_renames_created_at_to_linked_at(self):
        case = {"claim": _claim("c", "S.", "open", "supported", {"supports": 1, "contradicts": 0, "insufficient": 0}),
                "links": [{"evidence_identity": "ev1", "relationship": "supports", "created_at": "2026-01-01 00:00:00"}],
                "reliability": _reliability("single_source", "current", "not_independently_verified"), "adjudication": None}
        self.assertEqual(
            [{"evidence_identity": "ev1", "relationship": "supports", "linked_at": "2026-01-01 00:00:00"}],
            expected(case)["evidence"],
        )

    def test_missing_outputs_fail(self):
        self.assertTrue(all(r["status"] == "FAIL" for r in assess(plan(), {})))


if __name__ == "__main__":
    unittest.main()
