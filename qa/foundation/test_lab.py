import unittest
from lab import build, expected, compare, PROFILES

class LabTests(unittest.TestCase):
    def test_reproducible_and_bounded(self):
        self.assertEqual(build(),build())
        self.assertEqual(len(PROFILES),len(build()["profiles"]))
        self.assertLess(sum(len(p["offsets"]) for p in build()["profiles"]),200)

    def test_unknown_zero_and_partial_are_distinct(self):
        profiles={p["state"]:p for p in build()["profiles"]}
        self.assertIsNone(expected(profiles["empty"])["observed_events"]["observed_value"])
        self.assertEqual(0,expected(profiles["zero"])["observed_events"]["observed_value"])
        self.assertEqual("partial_source",expected(profiles["partial"])["failed_syncs"]["coverage"])

    def test_missing_or_incorrect_measurement_fails(self):
        results=compare(build(),{})
        self.assertEqual(63,len(results))
        self.assertTrue(all(r["status"]=="FAIL" for r in results))

if __name__=="__main__":
    unittest.main()
