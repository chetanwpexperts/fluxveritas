import unittest
from mutation_qa import mutate, compare, COMPARISON

class MutationTests(unittest.TestCase):
    def test_exact_anchor_required(self):
        self.assertEqual("abc X",mutate("abc Y","Y","X"))
        for source in ("abc","Y Y"):
            with self.assertRaises(ValueError):
                mutate(source,"Y","X")
    def test_semantic_mismatch_not_process_failure(self):
        cases=[{"cost":5,"benefit":8}]
        self.assertEqual([],compare(COMPARISON,cases,[3]))
        self.assertEqual([0],compare(COMPARISON,cases,[-3]))
        with self.assertRaises(ValueError):
            compare(COMPARISON,cases,[])
