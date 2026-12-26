"""Verify a restarted isolated CMS is executing the expected plugin version."""
import json
import sys
import time
import urllib.request

url, expected = sys.argv[1:3]
allowed = {
    'http://127.0.0.1:18881/usr/plugins/BlogHelper/push.php',
    'http://127.0.0.1:18882/index.php?rest_route=/blog-helper/v1/push',
}
if url not in allowed:
    raise SystemExit('Only isolated CMS fixture URLs are accepted')
last = None
for _ in range(30):
    try:
        with urllib.request.urlopen(url, timeout=3) as response:
            body = json.load(response)
        last = body.get('data', {}).get('version')
        if body.get('code') == 0 and last == expected:
            print('PASS running connector version:', last)
            sys.exit(0)
    except (OSError, ValueError, AttributeError) as error:
        last = str(error)
    time.sleep(0.5)
raise SystemExit('Connector version did not reload: expected %s; observed %r' % (expected, last))
