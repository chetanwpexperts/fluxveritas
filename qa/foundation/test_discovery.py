import unittest
import tempfile
import sqlite3
from pathlib import Path
from discovery import route_inventory, schema_inventory
from runner import Scenario

class DiscoveryTests(unittest.TestCase):
    def test_method_and_parameter_gaps_are_not_credited(self):
        rows = [{"uri":"login","method":"GET|HEAD","middleware":["guest"]},
                {"uri":"login","method":"POST","middleware":["guest"]},
                {"uri":"projects/{id}","method":"GET","middleware":["auth"]}]
        entries = route_inventory(rows, [Scenario("A","/login",200)])
        self.assertEqual(4,len(entries))
        self.assertEqual(1,sum(e["coverage"]=="SCENARIO_LINKED" for e in entries))
        self.assertTrue(next(e for e in entries if e["uri"]=="/projects/{id}")["dynamic"])
        self.assertEqual(entries,route_inventory(list(reversed(rows)),[Scenario("A","/login",200)]))

    def test_domain_route_not_credited(self):
        entries = route_inventory([{"uri":"login","method":"GET","domain":"example.test"}],[Scenario("A","/login",200)])
        self.assertEqual("NOT_TESTED",entries[0]["coverage"])

    def test_duplicate_route_identity_rejected(self):
        row={"uri":"login","method":"GET"}
        with self.assertRaises(ValueError):
            route_inventory([row,row],[])

    def test_schema_constraints_discovered_without_data(self):
        with tempfile.TemporaryDirectory() as temp:
            db=Path(temp)/"test.sqlite"
            with sqlite3.connect(db) as conn:
                conn.executescript("CREATE TABLE parent(id INTEGER PRIMARY KEY); CREATE TABLE child(id INTEGER PRIMARY KEY, parent_id INTEGER NOT NULL REFERENCES parent(id), secret TEXT UNIQUE); INSERT INTO child VALUES(1,1,'private-row-value');")
            tables=schema_inventory(db)
            child=next(t for t in tables if t["table"]=="child")
            self.assertEqual("parent",child["foreign_keys"][0]["table"])
            self.assertTrue(any(i["unique"] for i in child["indexes"]))
            self.assertNotIn("private-row-value",str(tables))
            self.assertEqual("NOT_TESTED",child["coverage"])

if __name__=="__main__":
    unittest.main()
