"""Run against isolated Docker Compose only; no external network requests."""
import base64, json, subprocess, urllib.request, urllib.parse, http.cookiejar, re, uuid, os, urllib.error
from pathlib import Path
from image_fixture import fixture_png, check_thumbnail
from fixture_http import verified_base
from admin_display import check_admin_display
BASE = verified_base("web" if os.environ.get("COMPOSE_FILE") in
                     ("compose.bt-production.yaml", "compose.bt-staging.yaml") else "central")
def dc(*args):
    return subprocess.check_output(["docker","compose","exec","-T","central",*args],text=True)
seed=json.loads(dc("php","/opt/cbh-tests/docker/seed.php"))
token=seed["token"]
def api(route, data=None, style=0, method="POST"):
    paths=[f"/index.php?r=api/{route}",f"/?r=api/{route}",f"/api/{route}"]
    req=urllib.request.Request(BASE+paths[style],data=json.dumps(data or {}).encode() if method=="POST" else None,headers={"Content-Type":"application/json"},method=method)
    with urllib.request.urlopen(req,timeout=75) as res:
        return json.load(res)
def check(route,data,code=0,fields=None,style=0):
    res=api(route,data,style)
    assert res["code"]==code,(route,res,code)
    assert "msg" in res
    if fields is not None: assert set(res["data"])==set(fields),(route,res)
    print("PASS",route,code)
    return res.get("data",{})
expected_version = re.search(r'define\("CBH_VERSION", "([^"]+)"\)', (Path(__file__).resolve().parents[2] / "server/core.php").read_text()).group(1)
for i in range(3):
    health = api("health",style=i,method="GET")
    assert health["code"] == 0 and health["data"]["cbh_version"] == expected_version, health
print("PASS all three health routes report source version", expected_version)
check("login",{},4001)
check("login",{"code":"local-fixture"},5000)  # no real WeChat credentials, no external request
for i in range(3):
    check("steps/last",{},401,style=i)
    check("steps/last",{"token":token},fields=["lastPushTime"],style=i)
check("steps/sync",{"token":token},4001)
check("steps/sync",{"token":token,"encryptedData":"invalid","iv":"invalid"},402)
assert check("steps/sync",seed,fields=["steps","stepDate","lastPushTime"])["steps"]==12345
assert not check("steps/push",seed,fields=["steps","stepDate","pushTime","forwarded","forwardMsg"])["forwarded"]
check("status/push",{"token":token},4001)
payload={"token":token,"emojiId":"xm","emojiName":"开心","customText":"回归测试","requestId":uuid.uuid4().hex}
r1=check("status/push",payload,fields=["pushTime","forwarded","forwardMsg"])
assert r1==check("status/push",payload,fields=["pushTime","forwarded","forwardMsg"])
check("status/push",dict(payload,customText="不同"),409)
check("talk/push",{"token":token},4001)
check("talk/push",{"token":token,"title":"测试","content":"真实正文","tags":["测试"],"location":{"name":"测试地点"}},fields=["pushTime","forwarded","forwardMsg"])
check("config/get",{"token":token},fields=["openid","blogType","siteUrl","apiUrl","secret"])
check("config/test",{"token":token},4003)
check("config/save",{"token":token,"blogType":"other","siteUrl":"https://example.org","apiUrl":"http://127.0.0.1","secret":"fixture-secret"},4001)
check("config/save",{"token":token,"blogType":"other","siteUrl":"https://example.org","apiUrl":"https://8.8.8.8/api","secret":"fixture-secret"},fields=["saved"])
assert check("config/get",{"token":token})["secret"]=="fixture-secret"
# Replace fixture binding directly to exercise blocked transfer without external network.
dc("php","-r","require '/var/www/html/core.php';cbh_query('UPDATE '.cbh_table('user_config').' SET api_url=? WHERE openid=?',['http://127.0.0.1','fixture_openid_2027']);")
check("config/test",{"token":token},5003)
assert not check("status/push",{"token":token,"emojiId":"xm"})["forwarded"]
# Upload a genuinely decodable PNG through multipart; check saved file and thumbnail.
png=fixture_png()
boundary="----CBH2027"
body=(f"--{boundary}\r\nContent-Disposition: form-data; name=\"token\"\r\n\r\n{token}\r\n--{boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"test.png\"\r\nContent-Type: image/png\r\n\r\n").encode()+png+f"\r\n--{boundary}--\r\n".encode()
req=urllib.request.Request(BASE+"/api/talk/upload",data=body,headers={"Content-Type":"multipart/form-data; boundary="+boundary})
with urllib.request.urlopen(req) as res:
    uploaded=json.load(res)
assert uploaded["code"]==0,uploaded
assert urllib.request.urlopen(uploaded["data"]["url"]).read()
print("PASS talk/upload")
# Reject disguised HTML and cross-user use of a newly uploaded image.
fake = body.replace(png, b"<html>not an image</html>")
req=urllib.request.Request(BASE+"/api/talk/upload",data=fake,headers={"Content-Type":"multipart/form-data; boundary="+boundary})
with urllib.request.urlopen(req) as res:
    assert json.load(res)["code"]==4001
other_token=dc("php","-r","require '/var/www/html/core.php';echo cbh_create_session('fixture_second_2027',base64_encode(random_bytes(16)));").strip()
check("talk/push",{"token":other_token,"images":[uploaded["data"]["url"]]},4001)
check("talk/push",{"token":token,"images":[uploaded["data"]["url"]]},fields=["pushTime","forwarded","forwardMsg"])
print("PASS image validation and ownership")
# Server configuration, private source files, and storage directory must be inaccessible.
for path in ("/cbh-config.php","/core.php","/src/Schema.php","/bin/migrate.php","/storage/"):
    try:
        urllib.request.urlopen(BASE+path)
        raise AssertionError("Private path accessible: "+path)
    except urllib.error.HTTPError as e:
        assert e.code in (403,404),(path,e.code)
print("PASS private paths protected")
# Admin auth, CSRF and pages.
jar=http.cookiejar.CookieJar(); opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
url=BASE+"/admin/"
login=opener.open(url).read().decode(); assert "中央管理后台" in login
csrf=re.search(r'name="csrf" value="([^"]+)"',login).group(1)
try:
    opener.open(url,urllib.parse.urlencode({"op":"login","csrf":"bad","username":"fixture-admin","password":"FixturePass2027!"}).encode())
    raise AssertionError("invalid CSRF accepted")
except urllib.error.HTTPError as e: assert e.code==403
html=opener.open(url,urllib.parse.urlencode({"op":"login","csrf":csrf,"username":"fixture-admin","password":"FixturePass2027!"}).encode()).read().decode()
assert "仪表盘" in html and "fixture-admin" in html
for page in ("dashboard","users","steps","status","talk","tasks","logs","images","settings","audit"):
    html=opener.open(url+"?page="+page).read().decode()
    assert "读取失败" not in html,page
print("PASS admin login, CSRF, dashboard and detail views")

# Assert actual admin operations and DB effects, not just successful page loads.
def admin_post(op, **data):
    page = opener.open(url).read().decode()
    csrf = re.search(r'name="csrf" value="([^"]+)"', page).group(1)
    return opener.open(url, urllib.parse.urlencode(dict(op=op, csrf=csrf, **data)).encode()).read().decode()

def fixture_sql(php):
    # All statements below are static, and execute only in the dedicated Compose service.
    return dc("php","-r","require '/var/www/html/core.php';if(cbh_cfg('db.name')!=='cbh_test'||cbh_cfg('db.host')!=='db')exit(2);"+php).strip()

openid="fixture_openid_2027"
dashboard=opener.open(url).read().decode()
business_count=int(fixture_sql("echo array_sum(array_map(function($t){return (int)cbh_fetch('SELECT COUNT(*) n FROM '.cbh_table($t))['n'];},['steps','status','talk']));"))
assert f"历史业务记录</span><strong>{business_count}</strong>" in dashboard
images_page=opener.open(url+"?page=images&month="+uploaded["data"]["url"].split("/")[-2]).read().decode()
assert uploaded["data"]["url"].split("/")[-1] in images_page
assert 'data-image-preview' in images_page and 'id="image-preview"' in images_page
assert 'loading="lazy"' in images_page and 'src="images.js"' in images_page
check_thumbnail(opener, url, uploaded["data"]["url"], (240,150))
print("PASS image gallery, real JPEG thumbnail, administrator auth and safe paths")
assert "fixture-secret" not in opener.open(url+"?page=users").read().decode()
print("PASS dashboard totals, image index and secret redaction")
check_admin_display(opener, url, fixture_sql, admin_post)

assert "已暂停用户服务" in admin_post("user_control",openid=openid,mode="suspend")
check("steps/last",{"token":token},403)
assert "已恢复用户服务" in admin_post("user_control",openid=openid,mode="resume")
check("steps/last",{"token":token},fields=["lastPushTime"])
print("PASS admin suspend and resume")
assert "切回 V1" not in opener.open(url+"?page=users").read().decode()
assert "协议由中央自动识别，不允许手动降级" in admin_post("protocol",openid=openid,mode="v1")
print("PASS admin cannot manually downgrade protocol")

task=json.loads(fixture_sql("echo json_encode(cbh_fetch('SELECT id,attempts,state,protocol FROM '.cbh_table('push_task').' WHERE openid=? ORDER BY id DESC LIMIT 1',['fixture_openid_2027']));"))
assert task["state"]=="blocked" and int(task["protocol"])==0
task_id=int(task["id"])
assert "协议探测失败" in admin_post("retry",id=task_id)
after=json.loads(fixture_sql("echo json_encode(cbh_fetch('SELECT attempts,state FROM '.cbh_table('push_task').' WHERE id=?',["+str(task_id)+"]));"))
assert int(after["attempts"])==int(task["attempts"]) and after["state"]=="blocked"
fixture_sql("""cbh_query('UPDATE '.cbh_table('push_task')." SET state='sending',updated_at=NOW()-INTERVAL 6 MINUTE WHERE id=?",["""+str(task_id)+"]);")
assert "已处理超时发送任务" in admin_post("mark_uncertain",id=task_id)
assert "V1 已发送结果不确定" in admin_post("retry",id=task_id)
after2=json.loads(fixture_sql("echo json_encode(cbh_fetch('SELECT attempts,state FROM '.cbh_table('push_task').' WHERE id=?',["+str(task_id)+"]));"))
assert after2["state"]=="uncertain" and int(after2["attempts"])==int(after["attempts"])
print("PASS admin safe retry, mark stale and V1 duplicate prevention")

# Preload only the dedicated fixture token's rate-limiting bucket; test the real HTTP guard.
scope_php="$key=hash('sha256','token:steps/last:'.hash('sha256',str_repeat('b',64)));"
fixture_sql(scope_php+"foreach([0,1] as $i)cbh_query('INSERT INTO '.cbh_table('rate_limit').' (scope,bucket,hits) VALUES (?,?,120) ON DUPLICATE KEY UPDATE hits=120',[$key,(int)floor(time()/60)+$i]);")
try:
    check("steps/last",{"token":token},429)
finally:
    fixture_sql(scope_php+"cbh_query('DELETE FROM '.cbh_table('rate_limit').' WHERE scope=?',[$key]);")
print("PASS HTTP rate limit")

assert "已撤销登录会话" in admin_post("user_control",openid=openid,mode="revoke")
check("steps/last",{"token":token},401)
assert "中央管理后台" in admin_post("logout")
assert "管理员账号" in opener.open(url+"?page=users").read().decode()
print("PASS revoke session and admin logout")
