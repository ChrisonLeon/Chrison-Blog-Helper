"""Exercise Nginx-only gates against the dedicated disposable BaoTa fixture."""
import os
import subprocess
import urllib.error
import urllib.request

assert os.environ.get("COMPOSE_FILE") in ("compose.bt-staging.yaml", "compose.bt-production.yaml")
assert os.environ.get("COMPOSE_PROJECT_NAME", "").startswith("cbh2027-bt-")
from fixture_http import verified_base
BASE = verified_base("web")

def php(source):
    return subprocess.check_output(
        ["docker", "compose", "exec", "-T", "central", "php", "-r",
         "require '/var/www/html/core.php';"
         "if(cbh_cfg('db.name')!=='cbh_test'||cbh_cfg('db.host')!=='db')exit(2);" + source],
        text=True,
    ).strip()

def expect_blocked(path, expected=(403, 404)):
    try:
        urllib.request.urlopen(BASE + path, timeout=15)
        raise AssertionError("Unexpected public path: " + path)
    except urllib.error.HTTPError as exc:
        assert exc.code in expected, (path, exc.code)
    print("PASS Nginx protected", path)

for private in ("/cbh-config.php", "/config.php", "/core.php", "/install.php",
                "/src/Schema.php", "/bin/migrate.php", "/storage/",
                "/deploy/nginx.conf.example"):
    expect_blocked(private)
# Synthetic executable fixture, using a randomized month/name, in the isolated volume.
# Do not leave any synthetic test files even on failure.
fixture = php("$d='/var/www/html/uploads/'.date('Ym');"
              "if(!is_dir($d)&&!mkdir($d,0755,true))exit(3);"
              "$f=$d.'/'.bin2hex(random_bytes(8)).'.php';"
              "if(file_put_contents($f,'<?php echo 2027;')===false)exit(4);"
              "echo str_replace('/var/www/html','',$f);")
try:
    expect_blocked(fixture, (404,))
finally:
    # Only PHP-generated hex path; never delete a directory or a real image.
    import re
    assert re.fullmatch(r"/uploads/[0-9]{6}/[a-f0-9]{16}\.php", fixture)
    php("if(!unlink('/var/www/html" + fixture + "'))exit(5);")
with urllib.request.urlopen(BASE + "/admin/images.js", timeout=15) as response:
    assert response.status == 200 and response.read()
print("PASS Nginx static admin assets")
print("PASS Nginx dedicated protection checks")
