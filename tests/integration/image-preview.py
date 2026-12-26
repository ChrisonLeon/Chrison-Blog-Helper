"""Focused image gallery HTTP regression, only against a dedicated test project."""
import http.cookiejar
import json
import os
import re
import subprocess
import urllib.error
import urllib.parse
import urllib.request
import uuid
from image_fixture import fixture_png, check_thumbnail

assert os.environ.get("COMPOSE_PROJECT_NAME") == "cbh2027-image-preview"
assert os.environ.get("CBH_TEST_HTTP_PORT") == "18081"
from fixture_http import verified_base
BASE = verified_base()
def dc(*args):
    return subprocess.check_output(["docker", "compose", "exec", "-T", "central", *args], text=True).strip()
def php(code):
    return dc("php", "-r", "require '/var/www/html/core.php';"
              "if(cbh_cfg('db.name')!=='cbh_test'||cbh_cfg('db.host')!=='db')exit(2);" + code)

# Dedicated synthetic account; no production connection or credentials.
token = php("echo cbh_create_session('fixture_image_preview_2027',base64_encode(random_bytes(16)));")
images = []
for variation in (0, 1):
    png = fixture_png(640, 400, variation)
    boundary = "----CBHPREVIEW" + uuid.uuid4().hex
    body = (f"--{boundary}\r\nContent-Disposition: form-data; name=\"token\"\r\n\r\n{token}\r\n"
            f"--{boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"fixture.png\"\r\n"
            "Content-Type: image/png\r\n\r\n").encode() + png + f"\r\n--{boundary}--\r\n".encode()
    req = urllib.request.Request(BASE+"/api/talk/upload", data=body,
                                 headers={"Content-Type":"multipart/form-data; boundary="+boundary})
    with urllib.request.urlopen(req, timeout=20) as res:
        uploaded = json.load(res)
    assert uploaded["code"] == 0, uploaded
    original = uploaded["data"]["url"]
    assert original.startswith(BASE + "/uploads/")
    with urllib.request.urlopen(original, timeout=10) as res:
        assert res.read() == png, "Original was unexpectedly modified"
    images.append(original)
print("PASS two distinct, real uploaded PNGs and original bytes retained")

admin = BASE+"/admin/"
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
login = opener.open(admin, timeout=10).read().decode()
csrf = re.search(r'name="csrf" value="([^"]+)"',login).group(1)
html = opener.open(admin, urllib.parse.urlencode({"op":"login","csrf":csrf,
                   "username":"fixture-admin","password":"FixturePass2027!"}).encode(),timeout=10).read().decode()
assert "仪表盘" in html
month = images[-1].split("/")[-2]
gallery = admin+"?page=images&month="+month
html = opener.open(gallery, timeout=10).read().decode()
for original in images:
    assert original.split("/")[-1] in html
for markup in ('data-image-preview','loading="lazy"','id="image-preview"','id="preview-prev"',
               'id="preview-next"','id="preview-zoom-in"','id="preview-copy"','id="preview-open"','src="images.js"'):
    assert markup in html, markup
with opener.open(admin+"images.js",timeout=10) as res:
    assert "showModal" in res.read().decode()
thumbs = [check_thumbnail(opener, admin, original, (240,150)) for original in images]
print("PASS gallery, original links, lazy load, preview controls and actual bounded JPEG thumbnails")

# Test a symlink to a safe fixture image; both list and thumbnail route must ignore it.
relative = "/".join(images[-1].split("/")[-2:])
assert re.fullmatch(r"[0-9]{6}/[a-f0-9]{16}\.png", relative)
link = uuid.uuid4().hex[:16]+".png"
link_relative = month+"/"+link
try:
    php("if(!symlink(cbh_uploads_dir().'/"+relative+"',cbh_uploads_dir().'/"+link_relative+"'))exit(3);")
    assert link not in opener.open(gallery,timeout=10).read().decode()
    try:
        opener.open(admin+"?"+urllib.parse.urlencode({"image_thumb":link_relative}),timeout=10)
        raise AssertionError("Symlink thumbnail accepted")
    except urllib.error.HTTPError as e:
        assert e.code == 404
finally:
    php("$p=cbh_uploads_dir().'/"+link_relative+"';if(is_link($p))unlink($p);")
print("PASS symlink rejected in gallery and thumbnail handler")

csrf = re.search(r'name="csrf" value="([^"]+)"',html).group(1)
opener.open(admin,urllib.parse.urlencode({"op":"logout","csrf":csrf}).encode(),timeout=10).read()
try:
    opener.open(thumbs[0],timeout=10)
    raise AssertionError("Thumbnail accepted after logout")
except urllib.error.HTTPError as e:
    assert e.code == 403
print("PASS thumbnail denied after logout")
print("PASS focused image-preview HTTP regression; browser interaction still requires visual check")
