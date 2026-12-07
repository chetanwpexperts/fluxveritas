import unittest
from business_qa import plan, expected_goal, assess

class BusinessOracleTests(unittest.TestCase):
    def test_plan_is_reproducible(self):
        self.assertEqual(plan(),plan())
        self.assertEqual(100,len(plan()["money"]))
        self.assertEqual(162,len(plan()["goals"]))

    def test_unknown_and_partial_never_certify_success(self):
        case={"direction":"at_most","target":0,"observed":None,"coverage":"no_source","due":"2026-12-06"}
        self.assertEqual("unknown",expected_goal(case))
        case.update(observed=0,coverage="partial_source")
        self.assertEqual("unverified_target",expected_goal(case))
        case.update(coverage="observed_records")
        self.assertEqual("target_met",expected_goal(case))

    def test_deadline_is_inclusive(self):
        case={"direction":"at_least","target":1,"observed":0,"coverage":"observed_records","due":"2026-12-07"}
        self.assertEqual("below_target",expected_goal(case))
        case["due"]="2026-12-06"
        self.assertEqual("past_due",expected_goal(case))

    def test_incomplete_evidence_fails(self):
        self.assertTrue(all(r["status"]=="FAIL" for r in assess(plan(),{})))

if __name__=="__main__":
    unittest.main()
