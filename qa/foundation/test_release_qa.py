import unittest
from release_qa import build,MIN_CASES

def report():
    r={"schema_version":1,"environment":"disposable-ci-sqlite","results":[],
       "inventory":{"status":"DISCOVERED","routes":[{"id":"r","method":"GET","uri":"/demo","scenario_ids":["h0"]}],
                    "tables":[{"table":"demo"}]},
       "generation":{"status":"GENERATED","scenarios":[{"id":"h0","method":"GET","route_template":"/demo"}]}}
    for suite,n in MIN_CASES.items():
        rows=[{"id":("h" if suite=="http" else suite)+str(i),"status":"PASS"} for i in range(n)]
        if suite=="http":
            r["results"]=rows
        else:
            r[suite]={"status":"PASS","results":rows}
    r["ai_adversarial"]["known_gap"]={"id":"AI-semantic-grounding","status":"INCONCLUSIVE"}
    return r

class ReleaseTests(unittest.TestCase):
    def test_clean_foundation_is_not_production_certification(self):
        r=build(report())
        self.assertEqual("PASS",r["foundation_status"])
        self.assertEqual("NOT_CERTIFIED",r["production_release_status"])
        self.assertEqual(1,r["route_traceability"]["partial_evidence"])
        self.assertEqual(0,r["schema_inventory"]["fully_verified"])
        self.assertEqual(1,len(r["known_gaps"]))
    def test_failure_blocks(self):
        r=report();r["security"]["results"][0]["status"]="FAIL"
        self.assertEqual("FAIL",build(r)["foundation_status"])
    def test_missing_suite_cases_block(self):
        r=report();r["security"]["results"]=[]
        self.assertEqual("FAIL",build(r)["foundation_status"])
    def test_missing_generated_case_blocks(self):
        r=report();r["generation"]["scenarios"][0]["id"]="absent"
        self.assertEqual("FAIL",build(r)["foundation_status"])
    def test_unlinked_route_not_claimed_covered(self):
        r=report();r["inventory"]["routes"].append({"id":"r2","method":"POST","uri":"/unknown","scenario_ids":[]})
        result=build(r)
        self.assertEqual(1,result["route_traceability"]["gaps"])
        self.assertEqual(50,result["route_traceability"]["linked_pass_percent"])
