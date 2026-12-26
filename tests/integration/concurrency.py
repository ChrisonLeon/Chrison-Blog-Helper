"""Bounded concurrent HTTP integration checks; only a uniquely named disposable MySQL fixture."""
import concurrent.futures
import json
import math
import os
import re
import subprocess
import time
import urllib.request
import uuid

assert os.environ.get("COMPOSE_FILE") == "compose.mysql.yaml"
assert re.fullmatch(r"cbh2027-final-\d{8}-\d{6}-\d+", os.environ.get("COMPOSE_PROJECT_NAME", ""))
from fixture_http import verified_base
BASE = verified_base()

def dc(*args):
    return subprocess.check_output(["docker", "compose", "exec", "-T", "central", *args], text=True).strip()

def php(code):
    return dc("php", "-r", "require '/var/www/html/core.php';"
              "if(cbh_cfg('db.name')!=='cbh_test'||cbh_cfg('db.host')!=='db')exit(2);" + code)

version = php("echo cbh_db()->getAttribute(PDO::ATTR_SERVER_VERSION);")
assert version.startswith("8.0.") and "mariadb" not in version.lower(), version
print("MySQL actual version:", version, flush=True)
seed = json.loads(dc("php", "/opt/cbh-tests/docker/seed.php"))
token = seed["token"]
# Internal, deliberately blocked synthetic destination: no outbound connection is attempted.
php("""cbh_query('INSERT INTO '.cbh_table('user_config').' (openid,blog_type,site_url,api_url,secret,created_at,updated_at) VALUES (?,?,?,?,?,NOW(),NOW())',
['fixture_openid_2027','other','https://example.invalid','http://127.0.0.1','isolated-concurrency-secret']);""")
marker = "cbh-parallel-" + uuid.uuid4().hex

def request(route, data=None):
    start = time.perf_counter()
    req = urllib.request.Request(BASE + "/api/" + route,
        data=json.dumps(data).encode() if data is not None else None,
        headers={"Content-Type": "application/json"} if data is not None else {})
    with urllib.request.urlopen(req, timeout=30) as result:
        response = json.load(result)
    return response, (time.perf_counter() - start) * 1000

def parallel(label, route, payloads, workers):
    start = time.perf_counter()
    with concurrent.futures.ThreadPoolExecutor(max_workers=workers) as pool:
        results = list(pool.map(lambda payload: request(route, payload), payloads))
    elapsed = time.perf_counter() - start
    latencies = sorted(t for _, t in results)
    p95 = latencies[math.ceil(len(latencies)*.95)-1]
    print(f"METRIC {label}: requests={len(results)} workers={workers} "
          f"elapsed_s={elapsed:.3f} rps={len(results)/elapsed:.1f} "
          f"p50_ms={latencies[len(latencies)//2]:.2f} p95_ms={p95:.2f} max_ms={max(latencies):.2f}", flush=True)
    return [v for v, _ in results]

health = parallel("health", "health", [None]*120, 12)
assert all(x["code"] == 0 for x in health)
reads = parallel("authenticated steps/last", "steps/last", [{"token":token}]*40, 8)
assert all(x["code"] == 0 for x in reads)

# Every request races on the same optional client requestId and fingerprint.
payload = {"token": token, "emojiId": "xm", "customText": marker, "requestId": uuid.uuid4().hex}
responses = parallel("same requestId", "status/push", [payload]*12, 12)
oks = [x for x in responses if x["code"] == 0]
assert oks and all(x["code"] in (0,409) for x in responses), responses
assert all(x == oks[0] for x in oks)
replay, _ = request("status/push", payload)
assert replay == oks[0] and replay["data"]["forwarded"] is False
conflict, _ = request("status/push", dict(payload, customText=marker+"-conflict"))
assert conflict["code"] == 409
print("PASS parallel same requestId, stable replay and conflicting payload rejection", flush=True)

# Identical content with 12 distinct identifiers represents 12 intentional user posts.
unique = [dict(payload, requestId=uuid.uuid4().hex) for _ in range(12)]
posts = parallel("distinct requestIds", "status/push", unique, 8)
assert all(x["code"] == 0 and x["data"]["forwarded"] is False for x in posts), posts
assert re.fullmatch(r"cbh-parallel-[a-f0-9]{32}", marker)
# Exact marker restricts the assertion to this invocation. The fixture database is disposable.
stats = json.loads(php("""
$m='""" + marker + """';
echo json_encode([
 'business'=>(int)cbh_fetch('SELECT COUNT(*) n FROM '.cbh_table('status').' WHERE openid=? AND custom_text=?',['fixture_openid_2027',$m])['n'],
 'tasks'=>(int)cbh_fetch('SELECT COUNT(*) n FROM '.cbh_table('push_task').' t JOIN '.cbh_table('status').' s ON t.business_id=s.id AND t.openid=s.openid WHERE t.action=? AND t.openid=? AND s.custom_text=?',['status','fixture_openid_2027',$m])['n'],
 'safe_tasks'=>(int)cbh_fetch('SELECT COUNT(*) n FROM '.cbh_table('push_task').' t JOIN '.cbh_table('status').' s ON t.business_id=s.id AND t.openid=s.openid WHERE t.action=? AND t.openid=? AND s.custom_text=? AND t.state=? AND t.attempts=0 AND t.protocol=0',['status','fixture_openid_2027',$m,'blocked'])['n'],
]);"""))
assert stats == {"business":13, "tasks":13, "safe_tasks":13}, stats
print("PASS exactly 13 business rows and 13 pre-send blocked tasks with zero write attempts; no duplicate writes", flush=True)
print("PASS bounded concurrency; local benchmark only, not production capacity", flush=True)
