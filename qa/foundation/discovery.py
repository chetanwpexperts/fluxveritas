"""Runtime inventory and exact scenario traceability; inventory is not verification."""
import json
import sqlite3
import subprocess
import hashlib

MAX_ROUTES = 2000
MAX_TABLES = 500

def route_inventory(rows, scenarios):
    if not isinstance(rows, list) or not rows or len(rows) > MAX_ROUTES:
        raise ValueError("Unexpected route inventory size")
    mapped = {}
    for scenario in scenarios:
        mapped.setdefault(scenario.path, []).append(scenario.id)
    entries = []
    keys = set()
    for row in rows:
        uri = "/" + row["uri"].lstrip("/")
        middleware = row.get("middleware") or []
        if isinstance(middleware, str):
            middleware = [middleware]
        for method in row["method"].split("|"):
            # HEAD is implicitly registered by Laravel for GET; track it separately.
            domain = row.get("domain") or ""
            key = (domain, method, uri)
            if key in keys:
                raise ValueError("Duplicate runtime route identity")
            keys.add(key)
            matches = mapped.get(uri, []) if method == "GET" and not domain else []
            entries.append({
                "id": "ROUTE-" + hashlib.sha256(json.dumps(key).encode()).hexdigest()[:20],
                "method": method, "uri": uri, "domain": domain,
                "name": row.get("name"), "middleware": sorted(middleware),
                "dynamic": "{" in uri, "scenario_ids": sorted(matches),
                "coverage": "SCENARIO_LINKED" if matches else "NOT_TESTED",
            })
    return sorted(entries, key=lambda e: (e["domain"], e["uri"], e["method"]))

def schema_inventory(db):
    with sqlite3.connect(db.as_uri() + "?mode=ro", uri=True) as conn:
        conn.row_factory = sqlite3.Row
        names = [row[0] for row in conn.execute(
            "SELECT name FROM sqlite_schema WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
        )]
        if not names or len(names) > MAX_TABLES:
            raise ValueError("Unexpected schema inventory size")
        tables = []
        for name in names:
            columns = [dict(row) for row in conn.execute(
                "SELECT name,type,\"notnull\",pk FROM pragma_table_info(?) ORDER BY cid", (name,))]
            foreign = [dict(row) for row in conn.execute(
                "SELECT id,seq,\"table\",\"from\",\"to\",on_update,on_delete FROM pragma_foreign_key_list(?) ORDER BY id,seq", (name,))]
            indexes = []
            for index in conn.execute("SELECT name,\"unique\",origin,partial FROM pragma_index_list(?) ORDER BY name", (name,)):
                item = dict(index)
                item["columns"] = [row[0] for row in conn.execute(
                    "SELECT name FROM pragma_index_info(?) ORDER BY seqno", (item["name"],))]
                indexes.append(item)
            tables.append({"table":name,"columns":columns,"foreign_keys":foreign,"indexes":indexes,
                           "coverage":"NOT_TESTED"})
        return tables

def discover(root, php, env, db, scenarios):
    output = subprocess.run([php,"artisan","route:list","--json","-v"], cwd=root, env=env,
                            stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, timeout=30, check=True)
    if len(output.stdout) > 4 * 1024 * 1024:
        raise ValueError("Route output exceeds budget")
    routes = route_inventory(json.loads(output.stdout), scenarios)
    tables = schema_inventory(db)
    linked = sum(bool(route["scenario_ids"]) for route in routes)
    return {"status":"DISCOVERED", "routes":routes, "tables":tables,
            "counts":{"routes":len(routes),"scenario_linked":linked,"route_gaps":len(routes)-linked,
                      "tables":len(tables),"schema_gaps":len(tables)}}
