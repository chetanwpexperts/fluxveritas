import unittest
from adjudication_qa import plan, expected, assess


class AdjudicationTests(unittest.TestCase):
    def test_seed_is_deterministic(self):
        self.assertEqual(plan(), plan())

    def test_resolve_without_contest_fails(self):
        result = expected({"ops": [{"op": "resolve", "resolution": "supported"}]})
        self.assertEqual([{"ok": False}], result["steps"])
        self.assertIsNone(result["current"])
        self.assertEqual([], result["history"])

    def test_resolve_after_contest_succeeds_and_is_current(self):
        result = expected({"ops": [{"op": "contest"}, {"op": "resolve", "resolution": "supported"}]})
        self.assertEqual([{"ok": True}, {"ok": True}], result["steps"])
        self.assertEqual({"resolution": "supported"}, result["current"])
        self.assertEqual([{"resolution": "supported", "claim_version": 1, "superseded": False}], result["history"])

    def test_revise_supersedes_prior_adjudication(self):
        result = expected({"ops": [{"op": "contest"}, {"op": "resolve", "resolution": "unresolved"}, {"op": "revise"}]})
        self.assertIsNone(result["current"])
        self.assertEqual([{"resolution": "unresolved", "claim_version": 1, "superseded": True}], result["history"])

    def test_second_round_after_revise_is_current_first_round_stays_superseded(self):
        ops = [{"op": "contest"}, {"op": "resolve", "resolution": "unresolved"}, {"op": "revise"},
               {"op": "contest"}, {"op": "resolve", "resolution": "contradicted"}]
        result = expected({"ops": ops})
        self.assertEqual({"resolution": "contradicted"}, result["current"])
        self.assertEqual(
            [{"resolution": "unresolved", "claim_version": 1, "superseded": True},
             {"resolution": "contradicted", "claim_version": 2, "superseded": False}],
            result["history"],
        )

    def test_second_resolve_in_same_round_overwrites_current_but_keeps_both_in_history(self):
        ops = [{"op": "contest"}, {"op": "resolve", "resolution": "unresolved"}, {"op": "resolve", "resolution": "supported"}]
        result = expected({"ops": ops})
        self.assertEqual({"resolution": "supported"}, result["current"])
        self.assertEqual(2, len(result["history"]))
        self.assertFalse(result["history"][0]["superseded"])  # same version as current, both count as "current version"
        self.assertFalse(result["history"][1]["superseded"])

    def test_resolve_remains_valid_after_revise_without_relinking_evidence(self):
        # revise() does not touch claim_evidence_links, so a contested claim stays
        # contested (and adjudicable) across a revision with no new evidence needed.
        ops = [{"op": "contest"}, {"op": "revise"}, {"op": "resolve", "resolution": "supported"}]
        result = expected({"ops": ops})
        self.assertEqual([{"ok": True}, {"ok": True}, {"ok": True}], result["steps"])
        self.assertEqual({"resolution": "supported"}, result["current"])
        self.assertEqual([{"resolution": "supported", "claim_version": 2, "superseded": False}], result["history"])

    def test_missing_outputs_fail(self):
        self.assertTrue(all(r["status"] == "FAIL" for r in assess(plan(), {})))


if __name__ == "__main__":
    unittest.main()
