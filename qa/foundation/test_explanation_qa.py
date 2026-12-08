import unittest
from explanation_qa import plan, expected, assess


def link(rel):
    return {"op": "link", "relationship": rel}


class ExplanationTests(unittest.TestCase):
    def test_seed_is_deterministic(self):
        self.assertEqual(plan(), plan())

    def test_no_evidence(self):
        result = expected({"ops": []})
        self.assertEqual("insufficient_evidence", result["conclusion"])
        self.assertEqual("evidence", result["basis"])
        self.assertEqual([], result["reasons"])
        self.assertEqual(["no_evidence", "historical_reliability_unavailable"], result["caveats"])

    def test_single_then_multi_source(self):
        single = expected({"ops": [link("supports")]})
        self.assertEqual("supported_by_evidence", single["conclusion"])
        self.assertIn("single_source", single["caveats"])
        multi = expected({"ops": [link("supports"), link("supports")]})
        self.assertNotIn("single_source", multi["caveats"])
        self.assertEqual([{"code": "supporting_evidence", "evidence": ["e0", "e1"]}], multi["reasons"])

    def test_adjudication_override_and_supersession(self):
        result = expected({"ops": [link("contradicts"), {"op": "resolve", "resolution": "supported"}]})
        self.assertEqual("adjudicated_supported", result["conclusion"])
        self.assertIn("adjudication_overrides_evidence", result["caveats"])
        self.assertEqual({"code": "human_adjudication", "resolution": "supported"}, result["reasons"][0])
        revised = expected({"ops": [link("contradicts"), {"op": "resolve", "resolution": "supported"}, {"op": "revise"}]})
        self.assertEqual("contradicted_by_evidence", revised["conclusion"])
        self.assertEqual(2, revised["version"])

    def test_evidence_after_adjudication_needs_time_to_pass(self):
        base = [link("supports"), link("contradicts"), {"op": "resolve", "resolution": "unresolved"}]
        same_instant = expected({"ops": base + [link("supports")]})
        self.assertNotIn("evidence_added_since_adjudication", same_instant["caveats"])
        later = expected({"ops": base + [{"op": "tick"}, link("supports")]})
        self.assertIn("evidence_added_since_adjudication", later["caveats"])

    def test_retraction_blocks_links_and_wins(self):
        result = expected({"ops": [link("supports"), {"op": "age"}, {"op": "retract"}, link("supports")]})
        self.assertEqual([{"ok": True}, {"ok": True}, {"ok": True}, {"ok": False}], result["steps"])
        self.assertEqual("retracted", result["conclusion"])
        self.assertIn("stale_evidence", result["caveats"])
        self.assertEqual([{"code": "supporting_evidence", "evidence": ["e0"]}], result["reasons"])

    def test_relink_keeps_first_relationship(self):
        result = expected({"ops": [link("supports"), {"op": "relink", "relationship": "contradicts"}]})
        self.assertEqual("supported_by_evidence", result["conclusion"])

    def test_resolve_without_contradiction_fails(self):
        result = expected({"ops": [{"op": "resolve", "resolution": "supported"}]})
        self.assertEqual([{"ok": False}], result["steps"])

    def test_assess_flags_mismatch_and_extra(self):
        fixture = {"cases": [{"ops": []}]}
        good = {"cases": [expected({"ops": []})]}
        self.assertEqual("PASS", assess(fixture, good)[0]["status"])
        bad = {"cases": [dict(expected({"ops": []}), conclusion="supported_by_evidence"), {}]}
        rows = assess(fixture, bad)
        self.assertEqual(["FAIL", "FAIL"], [r["status"] for r in rows])


if __name__ == "__main__":
    unittest.main()
