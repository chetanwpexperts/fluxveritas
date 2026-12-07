import unittest
from regression_qa import build,normalize,fingerprint

def report(rows):
    return {"schema_version":1,"environment":"disposable-ci-sqlite","results":rows}

class RegressionTests(unittest.TestCase):
    def test_regression_recovery_missing_and_new(self):
        old=report([{"id":id,"status":status} for id,status in
                    (("a","PASS"),("b","FAIL"),("c","PASS"),("d","PASS"))])
        now=report([{"id":id,"status":status} for id,status in
                    (("a","FAIL"),("b","PASS"),("d","BLOCKED"),("e","FAIL"))])
        rows={r["scenario"]:r for r in build(now,old)["results"] if r["suite"]=="http"}
        self.assertEqual(["REGRESSION","RECOVERED","MISSING_SCENARIO","COVERAGE_LOSS","NEW_DEFECT"],
                         [rows[x]["change"] for x in "abcde"])
    def test_no_baseline_is_not_regression_claim(self):
        result=build(report([{"id":"a","status":"FAIL","reason":"secret-value"}]))
        self.assertFalse(result["baseline_available"])
        self.assertNotIn("secret-value",str(result))
        self.assertEqual("UNBASELINED",result["defects"][0]["change"])
    def test_fingerprints_stable_and_scoped(self):
        self.assertEqual(fingerprint("http","a"),fingerprint("http","a"))
        self.assertNotEqual(fingerprint("http","a"),fingerprint("browser","a"))
    def test_duplicate_invalid_evidence_rejected(self):
        with self.assertRaises(ValueError):
            normalize(report([{"id":"a","status":"PASS"}]*2))
        with self.assertRaises(ValueError):
            normalize(report([{"id":"a","status":"UNKNOWN"}]))
    def test_known_gap_retained(self):
        r=report([])
        r["ai_adversarial"]={"status":"PASS","known_gap":{"id":"AI-semantic-grounding","status":"INCONCLUSIVE"}}
        rows=build(r)["defects"]
        gap=next(x for x in rows if x["scenario"]=="AI-semantic-grounding")
        self.assertFalse(gap["mandatory"])
