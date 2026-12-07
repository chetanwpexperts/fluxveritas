import unittest
from performance_qa import percentile,check_batch,burst

class PerformanceOracleTests(unittest.TestCase):
    def test_nearest_rank(self):
        self.assertEqual(19,percentile(list(range(1,21)),.95))
    def test_failures_and_latency_gate(self):
        self.assertEqual("PASS",check_batch([(10,True)]*8,8)["status"])
        self.assertEqual("FAIL",check_batch([(3001,True)]*8,8)["status"])
        self.assertEqual("FAIL",check_batch([(10,False)]*8,8)["status"])
    def test_missing_samples_and_budget(self):
        self.assertEqual("FAIL",check_batch([(10,True)],8)["status"])
        with self.assertRaises(ValueError):
            burst(1,5,32)
