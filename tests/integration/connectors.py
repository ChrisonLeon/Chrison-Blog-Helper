"""Real HTTP connector contract tests for official CMS installations. No external downloads."""
import hashlib,hmac,json,time,uuid,urllib.request,sys,sqlite3
url=sys.argv[1]; kind=sys.argv[2]; secret="fixture-connector-secret-2027"
def canonical(d):return json.dumps(d,ensure_ascii=False,sort_keys=True,separators=(",",":"))
def payload(action,version=1,**extra):
    d=dict(action=action,openid="fixture_user_2027",timestamp=str(int(time.time())),nonce=uuid.uuid4().hex,**extra)
    if version==2:
        d.update(protocol=2,requestId=uuid.uuid4().hex)
        d["sign2"]=hmac.new(secret.encode(),canonical(d).encode(),hashlib.sha256).hexdigest()
        d["sign"]=d["sign2"]
    else:
        key=str(d.get({"steps":"steps","status":"emojiId","storys":"title"}.get(action,""),""))
        d["sign"]=hashlib.sha256((action+d["openid"]+d["timestamp"]+d["nonce"]+key+secret).encode()).hexdigest()
    return d
def send(p,code=0):
    req=urllib.request.Request(url,data=json.dumps(p,ensure_ascii=False).encode(),headers={"Content-Type":"application/json"})
    with urllib.request.urlopen(req,timeout=35) as res:r=json.load(res)
    assert r["code"]==code,(p["action"],r,code)
    if p.get("protocol")==2 and code==0:
        text=p["requestId"]+":"+canonical(dict(code=r["code"],msg=r["msg"],data=r.get("data")))
        assert hmac.compare_digest(r["receipt"],hmac.new(secret.encode(),text.encode(),hashlib.sha256).hexdigest()),r
    print("PASS",kind,p["action"],p.get("protocol",1),code)
    return r
# All perfectly valid V1 actions, including ping, are rejected by the strict plugin.
send(payload("ping"),403)
send(payload("steps",steps=321),403)
send(payload("status",emojiId="xm",emojiName="开心"),403)
send(payload("storys",title="Must not publish",content="legacy"),403)
assert send(payload("ping",2))["data"]["protocols"]==[2]
invalid=payload("steps",2,steps=1);invalid["sign"]="0"*64;send(invalid,403)
p=payload("steps",2,steps=321);send(p);send(p)
p=payload("status",2,emojiId="xm",emojiName="开心",emoji="",customText="测试")
send(p);changed=dict(p,customText="篡改");send(changed,403);send(p)
story=payload("storys",2,title="CBH integration "+uuid.uuid4().hex,content="正文",tags=["fixture"],images=[],imageLayout="none",imagePosition="bottom")
r1=send(story);r2=send(story);assert r1["data"]==r2["data"]
# A V2 request with signature stripped cannot be accepted as legacy.
downgrade=dict(story);downgrade.pop("protocol");downgrade.pop("sign2");downgrade.pop("requestId");send(downgrade,403)
if kind=="typecho":
    db=sqlite3.connect(sys.argv[3])
    assert db.execute("select count(*) from typecho_blog_helper_wechat").fetchone()[0]==1
    assert db.execute("select count(*) from typecho_blog_helper_status").fetchone()[0]==1
    assert db.execute("select count(*) from typecho_contents where type='post'").fetchone()[0]==1
