"""Exercise real Typecho admin GET/POST operations, cookies and CSRF tokens."""
import hashlib
import hmac
import uuid
import http.cookiejar
import json
import sqlite3
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser

base, dbpath = sys.argv[1:]
assert base == 'http://127.0.0.1:18883' and '.test-runtime/typecho-admin-1.3.0/' in dbpath
db = sqlite3.connect(dbpath)
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

class Links(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.links, self.forms = [], []
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'a' and a.get('href'):
            self.links.append(a['href'])
        if tag == 'form' and a.get('action'):
            self.forms.append(a)

def req(url, data=None, referer=None, json_body=False):
    assert urllib.parse.urlparse(url).netloc == urllib.parse.urlparse(base).netloc
    headers = {}
    if referer:
        headers['Referer'] = referer
    if data is not None:
        if json_body:
            body = json.dumps(data).encode()
            headers['Content-Type'] = 'application/json'
        else:
            body = urllib.parse.urlencode(data).encode()
    else:
        body = None
    try:
        with opener.open(urllib.request.Request(url, body, headers), timeout=15) as r:
            return r.geturl(), r.read().decode('utf-8', errors='replace')
    except urllib.error.HTTPError as e:
        # Do not print HTML or signed URLs, even though this is a fixture.
        raise AssertionError(f'HTTP {e.code}: {urllib.parse.urlparse(url).path}') from e

def opt(name):
    row = db.execute('SELECT value FROM typecho_options WHERE name=? AND user=0', (name,)).fetchone()
    return row[0] if row else None

def values():
    raw = opt('plugin:BlogHelper')
    assert raw is not None, 'Plugin settings absent'
    result = json.loads(raw)
    assert isinstance(result, dict)
    return result

def plugin_action(action):
    page, html = req(base + '/admin/plugins.php')
    for ref in Links(html).links:
        url = urllib.parse.urljoin(page, ref)
        parsed = urllib.parse.urlparse(url)
        q = urllib.parse.parse_qs(parsed.query)
        if 'plugins-edit' in parsed.path and q.get(action) == ['BlogHelper']:
            req(url, referer=page)
            return
    raise AssertionError(f'No authenticated {action} link')

def config_save(settings):
    page, html = req(base + '/admin/options-plugin.php?config=BlogHelper')
    for form in Links(html).forms:
        url = urllib.parse.urljoin(page, form['action'])
        q = urllib.parse.parse_qs(urllib.parse.urlparse(url).query)
        if 'plugins-edit' in url and q.get('config') == ['BlogHelper']:
            req(url, settings, referer=page)
            return
    raise AssertionError('No BlogHelper configuration form')

# Login using the real admin form and its security token.
login_page, login_html = req(base + '/admin/login.php')
login = next((f for f in Links(login_html).forms if f.get('name') == 'login'), None)
assert login, 'Login form missing'
req(urllib.parse.urljoin(login_page, login['action']),
    {'name': 'fixtureadmin', 'password': 'FixtureAdminTestPassword2027', 'referer': base + '/admin/'},
    referer=login_page)
assert opt('version') is None and '1.3.0' in opt('generator'), 'Use actual installer options, no fake version'
plugin_action('activate')
assert 'BlogHelper' in json.loads(opt('plugins'))['activated']
assert len(values()['secret_key']) >= 16
print('PASS full installation, login, admin activation and native JSON config')
settings = {'secret_key': 'fixture-connector-secret-2027', 'storys_mid': '1',
            'lightbox': '0', 'require_v2': '0', 'storys_author': '1'}
config_save(settings)
assert all(str(values()[k]) == v for k, v in settings.items() if k!='require_v2')
assert str(values()['require_v2'])=='1'
print('PASS real POST config save')
# Inject the legacy serialized format that exposed the core 1.3 config-merge bug.
def ser(s):
    return f's:{len(s.encode())}:"{s}";'
legacy = f'a:{len(settings)}:{{' + ''.join(ser(k) + ser(v) for k,v in settings.items()) + '}'
db.execute("UPDATE typecho_options SET value=? WHERE name='plugin:BlogHelper' AND user=0", (legacy,))
db.commit()
config_save(settings)
assert all(str(values()[k]) == v for k,v in settings.items() if k!='require_v2')
assert str(values()['require_v2'])=='1'
print('PASS real POST heals legacy serialized configuration without changing key')
db.execute("INSERT INTO typecho_blog_helper_wechat (openid,steps,step_date,created) VALUES ('fixture',123,'2026-12-26','2026-12-26 00:00:00')")
db.commit()
plugin_action('deactivate')
assert 'BlogHelper' not in json.loads(opt('plugins'))['activated']
assert opt('plugin:BlogHelper') is None
assert json.loads(opt('blogHelperRetainedConfig'))['secret_key'] == settings['secret_key']
plugin_action('activate')
assert 'BlogHelper' in json.loads(opt('plugins'))['activated']
assert all(str(values()[k]) == v for k,v in settings.items() if k!='require_v2')
assert str(values()['require_v2'])=='1'
assert db.execute("SELECT steps FROM typecho_blog_helper_wechat WHERE openid='fixture'").fetchone() == (123,)
print('PASS real deactivate/reactivate retains settings, original key and historical row')
url = base + '/usr/plugins/BlogHelper/push.php'
_, health = req(url)
assert json.loads(health)['data']['version'] == '2027.0.2'
timestamp = int(time.time())
nonce = 'fixture-admin-ping'
openid = 'fixture'
sign = hashlib.sha256(f"ping{openid}{timestamp}{nonce}{settings['secret_key']}".encode()).hexdigest()
_, result = req(url, {'action':'ping','openid':openid,'timestamp':timestamp,'nonce':nonce,'sign':sign}, json_body=True)
assert json.loads(result)['code'] == 403
p={'action':'ping','openid':openid,'timestamp':str(timestamp),'nonce':uuid.uuid4().hex,'protocol':2,'requestId':uuid.uuid4().hex}
canonical=lambda data:json.dumps(data,sort_keys=True,ensure_ascii=False,separators=(',',':'))
p['sign']=p['sign2']=hmac.new(settings['secret_key'].encode(),canonical(p).encode(),hashlib.sha256).hexdigest()
_, result = req(url,p,json_body=True)
r=json.loads(result)
assert r['code']==0 and r['data']['protocols']==[2]
expected=hmac.new(settings['secret_key'].encode(),(p['requestId']+':'+canonical(dict(code=r['code'],msg=r['msg'],data=r.get('data')))).encode(),hashlib.sha256).hexdigest()
assert hmac.compare_digest(r['receipt'],expected)
print('PASS original key retained, V1 ping rejected, signed V2 ping accepted')
