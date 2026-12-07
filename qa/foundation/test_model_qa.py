import unittest
from model_qa import plan, projection_reference, delivery_reference, assess

class ModelTests(unittest.TestCase):
    def test_seed_and_bounds(self):
        self.assertEqual(plan(),plan())
        self.assertEqual(224,len(plan()["projection"]))
        self.assertEqual(8,len(plan()["delivery"]))

    def test_projection_unknown_and_clamp(self):
        self.assertIsNone(projection_reference({"observed":None,"direction":"at_least","target":1,"delta":5})["projected"])
        p=projection_reference({"observed":1,"direction":"at_most","target":0,"delta":5})
        self.assertEqual(0,p["gap"])
        self.assertTrue(p["clamped"])

    def test_terminal_failure_cannot_resurrect(self):
        steps=delivery_reference({"outcomes":[False,False,False],"times":[0,29,30,89,90,999]})
        self.assertEqual(["retry","skipped","retry","skipped","failed","skipped"],[s["outcome"] for s in steps])
        self.assertEqual(0,steps[-1]["receipts"])

    def test_missing_outputs_fail(self):
        self.assertTrue(all(r["status"]=="FAIL" for r in assess(plan(),{})))

if __name__=="__main__":
    unittest.main()
