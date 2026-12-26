"""Compare synthetic historical rows before/after overwriting only plugin files."""
import json, pathlib, sqlite3, sys

phase, dbpath, snapshot = sys.argv[1:4]
db = sqlite3.connect(dbpath)
db.row_factory = sqlite3.Row
tables = ('blog_helper_wechat', 'blog_helper_status', 'blog_helper_log',
          'contents', 'relationships', 'fields')
def rows(table):
    return [dict(row) for row in db.execute('SELECT * FROM typecho_' + table)]
settings = db.execute("SELECT value FROM typecho_options WHERE name='plugin:BlogHelper' AND user=0").fetchone()[0]
path = pathlib.Path(snapshot)
if phase == 'before':
    path.write_text(json.dumps({'settings': settings, 'tables': {t: rows(t) for t in tables}}, ensure_ascii=False), encoding='utf-8')
    print('Captured isolated Typecho legacy data and configuration')
elif phase == 'after':
    before = json.loads(path.read_text(encoding='utf-8'))
    assert settings == before['settings'], 'legacy plugin configuration changed unexpectedly'
    for table in tables:
        current = rows(table)
        for old in before['tables'][table]:
            assert any(all(row.get(k) == v for k, v in old.items()) for row in current), 'legacy row changed: ' + table
    for table in ('blog_helper_wechat', 'blog_helper_status'):
        assert len(rows(table)) == len(before['tables'][table]) + 1, 'duplicate or missing new record: ' + table
    assert db.execute("SELECT COUNT(*) FROM typecho_contents WHERE type='post'").fetchone()[0] == 2
    assert db.execute('SELECT COUNT(*) FROM typecho_blog_helper_receipt').fetchone()[0] == 3
    print('PASS Typecho in-place file upgrade: historical rows/config retained; V2 receipts and single publication')
else:
    raise ValueError('unexpected phase')
