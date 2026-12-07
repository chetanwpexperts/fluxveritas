import unittest
from api_qa import signature, snapshot
from pathlib import Path
import sqlite3
import tempfile

class ApiOracleTests(unittest.TestCase):
    def test_signature_changes_with_body_and_timestamp(self):
        self.assertEqual(signature("key",1,b"body"),signature("key",1,b"body"))
        self.assertNotEqual(signature("key",1,b"body"),signature("key",2,b"body"))
        self.assertNotEqual(signature("key",1,b"body"),signature("key",1,b"other"))

    def test_snapshot_is_sorted_and_restricted_to_contract_fields(self):
        with tempfile.TemporaryDirectory() as temp:
            db=Path(temp)/"qa.sqlite"
            with sqlite3.connect(db) as conn:
                conn.executescript("CREATE TABLE webhook_events(webhook_source_id INTEGER,external_id TEXT,kind TEXT,occurred_at TEXT,secret TEXT); INSERT INTO webhook_events VALUES(2,'b','k','t','private'); INSERT INTO webhook_events VALUES(1,'a','k','t','private');")
            self.assertEqual([(1,"a","k","t"),(2,"b","k","t")],snapshot(db))

if __name__=="__main__":
    unittest.main()
