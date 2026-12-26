import re, pathlib, hashlib, sys, os
root=pathlib.Path(__file__).resolve().parents[1]
read=lambda p:(root/p).read_text()
routes=set(re.findall(r"'([^']+)'\s*=>\s*'cbh_api_",read('server/index.php')))
expected={'health','login','steps/last','steps/sync','steps/push','status/push','talk/upload','talk/push','config/get','config/save','config/test'}
assert routes==expected,(routes,expected)
print("PASS 10 mini-program interfaces + health")
mini=pathlib.Path(os.environ.get('CBH_MINIPROGRAM_ROOT', root/'unavailable-mini-program'))/'utils/api.js'
if mini.exists():
    actual=set(re.findall(r"(?:rawRequest|request)\('/([^']+)'",mini.read_text()))
    if "buildUrl('talk/upload')" in mini.read_text():actual.add("talk/upload")
    assert actual==expected-{'health'},actual
    print("PASS exact route coverage vs read-only mini-program source")
tables=set(re.findall(r"'{p}(\w+)'\s*=>",read('server/src/Schema.php')))
assert tables=={'log','steps','status','talk','user_config','session'}
assert not re.search(r'\b(DROP TABLE|TRUNCATE TABLE|DELETE FROM)\b',read('server/src/Schema.php'),re.I)
old=pathlib.Path(os.environ.get('CBH_LEGACY_ROOT', root/'unavailable-legacy'))/'server/install.php'
if old.exists():
    ddl=lambda s:re.search(r'const CBH_TABLES_SQL\s*=\s*\[(.*?)\];',s,re.S).group(1)
    assert ddl(old.read_text())==ddl(read('server/src/Schema.php'))
    print("PASS 6 legacy table DDL definitions byte-for-byte unchanged")
for name in ['Protocol.php','SafeHttp.php']:
    original=(root/'shared'/name).read_bytes()
    for loc in ['server/src','blog-connectors/typecho/BlogHelper/includes','blog-connectors/wordpress/blog-helper/includes']:
        assert (root/loc/name).read_bytes()==original,loc
    print("PASS shared module synchronized",name)
for name in ['Steps','Status','Talk']:
    code=read(f'server/src/{name}.php')
    assert "'forwarded' => $forwarded" in code and "'forwardMsg' => $forwarded ? '' : $forwardMsg" in code
print("PASS synchronous forwarded response field preservation")
for f in ['server/src/Forward.php','server/src/Wechat.php','shared/SafeHttp.php']:
    assert 'CURLOPT_FOLLOWLOCATION=>true' not in read(f)
assert 'CURLOPT_RESOLVE' in read('shared/SafeHttp.php')
assert 'unsafe_target' in read('shared/SafeHttp.php')
assert "'sign']=$payload['sign2']" in read('server/src/Forward.php')
print("PASS static outbound transport and V2 downgrade safeguards")
for plug in ['blog-connectors/typecho/BlogHelper','blog-connectors/wordpress/blog-helper']:
    p=root/plug
    old_p=pathlib.Path(os.environ.get('CBH_LEGACY_ROOT', root/'unavailable-legacy'))/plug
    if old_p.exists():
        for asset in (old_p/'assets').rglob('*'):
            if asset.is_file() and asset.name!='.DS_Store':
                assert hashlib.sha256(asset.read_bytes()).digest()==hashlib.sha256((p/asset.relative_to(old_p)).read_bytes()).digest()
        print("PASS preserved original plugin assets",plug)
assert "blog-helper/v1" in read('blog-connectors/wordpress/blog-helper/includes/Rest.php')
assert "blog_helper_steps" in read('blog-connectors/wordpress/blog-helper/includes/Frontend.php')
assert "blog_helper_status" in read('blog-connectors/wordpress/blog-helper/includes/Frontend.php')
assert "/usr/plugins/BlogHelper/push.php" in read('blog-connectors/typecho/BlogHelper/Plugin.php')
assert "function latestSteps" in read('blog-connectors/typecho/BlogHelper/Api.php')
assert "function latestStatus" in read('blog-connectors/typecho/BlogHelper/Api.php')
print("PASS plugin entrypoints and public template/shortcode names")
