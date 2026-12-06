import unittest
import itertools
from generator import pairwise, generate, PRIVATE_ROUTES, NUMERIC_ROUTES, MAX_GENERATED

class GeneratorTests(unittest.TestCase):
    def test_pairwise_covers_every_pair_reproducibly(self):
        factors=(("a","b","c"),(1,2),(True,False),("x","y","z"))
        rows=pairwise(factors,123)
        self.assertEqual(rows,pairwise(factors,123))
        for i,j in itertools.combinations(range(len(factors)),2):
            self.assertEqual(set(itertools.product(factors[i],factors[j])),{(r[i],r[j]) for r in rows})

    def test_budget_is_enforced(self):
        with self.assertRaises(ValueError):
            pairwise(tuple(tuple(range(8)) for _ in range(6)))

    def test_missing_route_never_removes_contract(self):
        cases, meta=generate({"routes":[]})
        self.assertTrue(meta["missing_policy_routes"])
        self.assertEqual(set(PRIVATE_ROUTES)|set(NUMERIC_ROUTES),set(meta["missing_policy_routes"]))
        self.assertTrue(any(c.path=="/projects" and c.expected_status==302 for c in cases))

    def test_generation_is_stable_and_bounded(self):
        inventory={"routes":[{"uri":p,"method":"GET","domain":""} for p in sorted(PRIVATE_ROUTES|set(NUMERIC_ROUTES))]}
        cases,meta=generate(inventory)
        self.assertEqual([],meta["missing_policy_routes"])
        self.assertEqual((cases,meta),generate(inventory))
        self.assertLessEqual(len(cases),MAX_GENERATED)
        self.assertEqual(len(cases),len({c.id for c in cases}))
        self.assertTrue(any(c.expected_status==404 for c in cases))
        self.assertTrue(any(c.expected_status==401 for c in cases))

if __name__=="__main__":
    unittest.main()
