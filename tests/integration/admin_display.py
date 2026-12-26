"""Read-only admin display regression, with disposable fixture-only seed rows."""
import json
import re
import uuid


def check_admin_display(opener, url, fixture_sql, admin_post):
    prefix = "aa_ui_" + uuid.uuid4().hex[:12]
    ids = {name: prefix + "_" + name for name in ("bound", "empty", "partial", "session", "newer_bound", "legacy_push", "secret_only", "expired_session")}
    php_ids = "$ids=json_decode('" + json.dumps(ids) + "',true);"
    # These synthetic records live only in the guarded Compose database.
    # Config creation and the most recent login intentionally postdate a historical log.
    try:
        fixture_sql(php_ids + """
            cbh_query('INSERT INTO '.cbh_table('user_config').' (openid,blog_type,site_url,api_url,secret,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',
                [$ids['bound'],'typecho','https://example.invalid','https://example.invalid/push','fixture-ui-secret','2025-05-02 11:00:00','2025-05-02 11:00:00']);
            cbh_query('INSERT INTO '.cbh_table('user_config').' (openid,created_at,updated_at) VALUES (?,NOW(),NOW())',[$ids['empty']]);
            cbh_query('INSERT INTO '.cbh_table('user_config').' (openid,api_url,created_at,updated_at) VALUES (?,?,NOW(),NOW())',[$ids['partial'],'https://example.invalid/push']);
            cbh_create_session($ids['session'],base64_encode(random_bytes(16)));
            cbh_create_session($ids['partial'],base64_encode(random_bytes(16)));
            cbh_create_session($ids['expired_session'],base64_encode(random_bytes(16)));
            cbh_query('UPDATE '.cbh_table('session').' SET created_at=?,expires_at=? WHERE openid=?',['2025-03-01 00:00:00','2025-04-01 00:00:00',$ids['expired_session']]);
            cbh_query('INSERT INTO '.cbh_table('user_config').' (openid,secret,created_at,updated_at) VALUES (?,?,NOW(),NOW())',[$ids['secret_only'],'fixture-ui-secret']);
            cbh_create_session($ids['bound'],base64_encode(random_bytes(16)));
            cbh_query('INSERT INTO '.cbh_table('log').' (openid,action,result,created_at) VALUES (?,?,?,?)',[$ids['bound'],'login',1,'2024-04-03 12:34:56']);
            cbh_query('INSERT INTO '.cbh_table('log').' (openid,action,result,created_at) VALUES (?,?,?,?)',[$ids['empty'],'steps/push',0,'2024-06-01 09:00:00']);
            foreach([0,1,2,3,9] as $state){
                cbh_query('INSERT INTO '.cbh_table('steps').' (openid,steps,step_date,forward_status,created_at) VALUES (?,1,CURRENT_DATE,?,NOW())',[$ids['bound'],$state]);
                cbh_query('INSERT INTO '.cbh_table('status').' (openid,forward_status,created_at) VALUES (?,?,NOW())',[$ids['bound'],$state]);
                cbh_query('INSERT INTO '.cbh_table('talk').' (openid,forward_status,created_at) VALUES (?,?,NOW())',[$ids['bound'],$state]);
            }
            foreach([0,1,9] as $state)cbh_query('INSERT INTO '.cbh_table('log').' (openid,action,result,created_at) VALUES (?,?,?,NOW())',[$ids['bound'],'status/push',$state]);
            // Opposite chronological/OpenID order, tied times spanning page boundaries,
            // older user with newer activity, and a legacy-only steps timestamp.
            cbh_query('INSERT INTO '.cbh_table('user_config').' (openid,api_url,secret,created_at,updated_at) VALUES (?,?,?,?,?)',
                [$ids['newer_bound'],'https://example.invalid/push','fixture-ui-secret','2025-10-01 00:00:00','2025-10-01 00:00:00']);
            cbh_query('INSERT INTO '.cbh_table('user_config').' (openid,created_at,updated_at,last_push_at) VALUES (?,?,?,?)',
                [$ids['legacy_push'],'2025-01-01 00:00:00','2025-02-01 00:00:00','2025-02-01 00:00:00']);
            cbh_query('INSERT INTO '.cbh_table('status').' (openid,forward_status,created_at) VALUES (?,2,?)',[$ids['newer_bound'],'2025-10-02 00:00:00']);
            cbh_query('INSERT INTO '.cbh_table('steps').' (openid,steps,step_date,forward_status,created_at) VALUES (?,1,CURRENT_DATE,1,?)',[$ids['partial'],'2025-11-01 09:00:00']);
            cbh_query('INSERT INTO '.cbh_table('status').' (openid,forward_status,created_at) VALUES (?,2,?)',[$ids['partial'],'2026-01-01 09:00:00']);
            cbh_query('INSERT INTO '.cbh_table('talk').' (openid,forward_status,created_at) VALUES (?,3,?)',[$ids['partial'],'2026-02-03 09:00:00']);
            cbh_query('INSERT INTO '.cbh_table('steps').' (openid,steps,step_date,forward_status,created_at) VALUES (?,1,CURRENT_DATE,3,?)',[$ids['session'],'2026-02-02 09:00:00']);
            for($i=0;$i<52;$i++){
                $date='2025-12-'.sprintf('%02d',1+intdiv(51-$i,6)).' 12:00:00';
                foreach(['bound','empty'] as $group){
                    cbh_query('INSERT INTO '.cbh_table('user_config').' (openid,api_url,secret,created_at,updated_at) VALUES (?,?,?,?,?)',
                        [$ids[$group].'_page_'.sprintf('%02d',$i),$group==='bound'?'https://example.invalid/push':'',$group==='bound'?'fixture-ui-secret':'',$date,$date]);
                }
                $sessionId=$ids['session'].'_page_'.sprintf('%02d',$i);
                cbh_create_session($sessionId,base64_encode(random_bytes(16)));
                cbh_query('UPDATE '.cbh_table('session').' SET created_at=? WHERE openid=?',[$date,$sessionId]);
            }
        """)

        def get(query):
            page = opener.open(url + query).read().decode()
            assert "读取失败" not in page, query
            return page

        def row(page, openid):
            found = re.search(r"<tr><td>" + re.escape(openid) + r"</td>.*?</tr>", page, re.S)
            assert found, openid
            return found.group()

        # Assert global ordering over every page, including ties and missing push
        # history. Check displayed values, not merely a query's ORDER BY clause.
        def collect(binding, sort):
            pages = []
            records = []
            for p in range(1, 10):
                html = get(f"?page=users&binding={binding}&sort={sort}&p={p}")
                pages.append(html)
                assert f'binding={binding}&amp;sort={sort}" aria-current="page"' in html
                heading = "创建时间" if sort == "created" else "最近推送时间"
                assert f'aria-sort="descending">{heading} ↓' in html
                data = re.findall(
                    r'<tr><td>([^<]+)</td><td>[^<]*</td><td>[^<]*</td>'
                    r'<td class="date-cell">([^<]+)</td><td class="date-cell">([^<]+)</td>', html)
                assert len(data) <= 50
                records.extend(data)
                if f'href="?page=users&amp;p={p+1}&amp;binding={binding}&amp;sort={sort}"' not in html:
                    break
            else:
                raise AssertionError("unexpected fixture pagination")
            assert len(pages) >= 2
            assert len({r[0] for r in records}) == len(records), (binding, sort)
            keys = [(r[1] if r[1] != "—" else "",) if sort == "created"
                    else (r[2] if r[2] != "—" else "", r[1] if r[1] != "—" else "")
                    for r in records]
            assert keys == sorted(keys, reverse=True), (binding, sort, records)
            return pages, records

        categories = {"bound": ("已绑定博客", "bound"),
                      "unbound": ("未完成绑定", "empty"),
                      "login-only": ("仅登录用户", "session")}
        results = {}
        for category in categories:
            created_pages, created = collect(category, "created")
            push_pages, pushed = collect(category, "pushed")
            results[category] = (created_pages, created, push_pages, pushed)
        bpages, bcreated, bpush_pages, bpushed = results["bound"]
        upages, ucreated, upush_pages, upushed = results["unbound"]
        lpages, lcreated, lpush_pages, lpushed = results["login-only"]
        bound, unbound, login_only = map("".join, (bpages, upages, lpages))
        assert 'sort=created" aria-current="true"' in get("?page=users")
        assert 'sort=created" aria-current="true"' in get("?page=users&sort[]=pushed")
        assert 'sort=created" aria-current="true"' in get("?page=users&sort=openid")
        assert 'binding=bound&amp;sort=created" aria-current="page"' in get("?page=users&binding[]=login-only")
        assert "创建时间" in bound and "最早可查时间" in bound
        assert "2024-04-03 12:34:56" in row(bound, ids["bound"])
        assert "<td>未完成绑定</td>" in row(unbound, ids["empty"])
        assert "2024-06-01 09:00:00" in row(unbound, ids["empty"])
        assert "<td>未完成绑定</td>" in row(unbound, ids["partial"])
        assert "<td>未完成绑定</td>" in row(unbound, ids["secret_only"])
        assert "<td>仅登录</td>" in row(login_only, ids["session"])
        assert "<td>仅登录</td>" in row(login_only, ids["expired_session"])
        assert "fixture-ui-secret" not in bound + unbound + login_only

        # Independent database populations rather than reproducing the UI's CASE
        # over the union. Applies to all users, not just the seeded test records.
        expected = json.loads(fixture_sql("""
            $c=cbh_table('user_config');$s=cbh_table('session');
            echo json_encode([
                'bound'=>cbh_query('SELECT openid FROM '.$c.' WHERE OCTET_LENGTH(api_url)>0 AND OCTET_LENGTH(secret)>0')->fetchAll(PDO::FETCH_COLUMN),
                'unbound'=>cbh_query('SELECT openid FROM '.$c.' WHERE COALESCE(OCTET_LENGTH(api_url),0)=0 OR COALESCE(OCTET_LENGTH(secret),0)=0')->fetchAll(PDO::FETCH_COLUMN),
                'login-only'=>cbh_query('SELECT s.openid FROM '.$s.' s LEFT JOIN '.$c.' c ON c.openid=s.openid WHERE c.openid IS NULL')->fetchAll(PDO::FETCH_COLUMN),
            ]);
        """))
        union = set()
        for category, (label, fixture_group) in categories.items():
            created_pages, created, push_pages, pushed = results[category]
            actual = {r[0] for r in created}
            assert actual == set(expected[category]) == {r[0] for r in pushed}
            assert not (union & actual), category
            union.update(actual)
            assert [r[0] for r in created if r[0].startswith(ids[fixture_group] + "_page_")] == [
                ids[fixture_group] + f"_page_{i:02d}" for i in sorted(range(52), key=lambda i: ((51-i)//6, i), reverse=True)]
            for html in (bound, unbound, login_only):
                assert f'{label} <span class="tab-count">{len(actual)}</span>' in html
        config_count = int(fixture_sql("echo cbh_fetch('SELECT COUNT(*) n FROM '.cbh_table('user_config'))['n'];"))
        known_count = int(fixture_sql("echo cbh_fetch('SELECT COUNT(*) n FROM (SELECT openid FROM '.cbh_table('user_config').' UNION SELECT openid FROM '.cbh_table('session').') u')['n'];"))
        assert config_count == len(expected["bound"]) + len(expected["unbound"])
        assert known_count == len(union)
        assert f'博客配置表：<b>{config_count}</b>' in bound
        assert f'三类合计 <b>{known_count}</b>' in bound
        assert f'已知用户</span><strong>{known_count}</strong>' in get("?page=dashboard")
        print("PASS three exclusive user categories and independently reconciled config/session counts, including expired sessions")

        bc_order = [r[0] for r in bcreated]
        bp_order = [r[0] for r in bpushed]
        assert bc_order.index(ids["newer_bound"]) < bc_order.index(ids["bound"])
        assert bp_order.index(ids["bound"]) < bp_order.index(ids["newer_bound"])
        ud = {r[0]: r[1:] for r in upushed}
        ld = {r[0]: r[1:] for r in lpushed}
        assert ud[ids["partial"]][1] == "2026-02-03 09:00:00"
        assert ld[ids["session"]][1] == "2026-02-02 09:00:00"
        assert ud[ids["legacy_push"]][1] == "2025-02-01 00:00:00"
        assert ud[ids["empty"]][1] == "—"
        for category, user in (("unbound", ids["empty"]), ("login-only", ids["session"])):
            push_pages = results[category][2]
            assert "重新探测" not in row("".join(push_pages), user)
            user_page = next(i for i, html in enumerate(push_pages, 1) if re.search(r"<tr><td>" + re.escape(user) + r"</td>", html))
            result = admin_post("user_control", openid=user, mode="suspend", binding=category, sort="pushed", p=user_page)
            assert "已暂停用户服务" in result and f'binding={category}&amp;sort=pushed" aria-current="page"' in result
            assert f"第 {user_page} 页" in result and "恢复服务" in row(result, user)
            result = admin_post("user_control", openid=user, mode="resume", binding=category, sort="pushed", p=user_page)
            assert "已恢复用户服务" in result and 'sort=pushed" aria-current="true"' in result
            assert "暂停服务" in row(result, user)
        print("PASS admin chronological sorting before pagination, all three tabs, all push types, stable ties, nulls and preserved sort")

        # Classification is live: an existing session moves to incomplete once
        # config appears and to bound once completed, never duplicates in tabs.
        fixture_sql(php_ids + """
            cbh_query('INSERT INTO '.cbh_table('user_config').' (openid,created_at,updated_at) VALUES (?,NOW(),NOW())',[$ids['expired_session']]);
        """)
        _, moved = collect("unbound", "created")
        _, remaining = collect("login-only", "created")
        assert ids["expired_session"] in {r[0] for r in moved}
        assert ids["expired_session"] not in {r[0] for r in remaining}
        fixture_sql(php_ids + """
            cbh_query('UPDATE '.cbh_table('user_config').' SET api_url=?,secret=? WHERE openid=?',['https://example.invalid/push','fixture-ui-secret',$ids['expired_session']]);
        """)
        _, moved = collect("bound", "created")
        _, remaining = collect("unbound", "created")
        assert ids["expired_session"] in {r[0] for r in moved}
        assert ids["expired_session"] not in {r[0] for r in remaining}
        print("PASS user moves between categories as configuration is created and completed")

        labels = {"0": "未记录结果（旧记录）", "1": "转发成功", "2": "转发未成功", "3": "尚未转发", "9": "未知状态（9）"}
        for section in ("steps", "status", "talk"):
            html = get(f"?page={section}&openid={ids['bound']}")
            for code, label in labels.items():
                assert re.search(r'data-status-code="' + code + r'"[^>]*>' + re.escape(label) + r'</span>', html), (section, code)
        html = get(f"?page=logs&openid={ids['bound']}")
        for code, label in {"0": "未成功", "1": "成功", "9": "未知状态（9）"}.items():
            assert re.search(r'data-status-code="' + code + r'"[^>]*>' + re.escape(label) + r'</span>', html), code
        print("PASS admin business and log status labels, including legacy and unknown values")

        dashboard = get("?page=dashboard")
        tasks = json.loads(fixture_sql("""echo json_encode(cbh_query('SELECT state,COUNT(*) n FROM '.cbh_table('push_task').' GROUP BY state')->fetchAll());"""))
        counts = {r["state"]: int(r["n"]) for r in tasks}
        for state in ("sending", "blocked", "uncertain"):
            assert re.search(r'data-task-count="' + state + r'"[^>]*>[^<]*<b>' + str(counts.get(state, 0)) + r'</b>', dashboard), state
            assert f'href="?page=tasks&amp;state={state}"' in dashboard
        assert f'待核对任务</span><strong>{sum(counts.get(k,0) for k in ("sending","blocked","uncertain"))}</strong>' in dashboard
        print("PASS dashboard pending tasks total and separate state links")
    finally:
        # Only delete this invocation's explicitly named synthetic fixture rows.
        fixture_sql(php_ids + """
            $fixtureIds=array_values($ids);
            for($i=0;$i<52;$i++)foreach(['bound','empty','session'] as $group)$fixtureIds[]=$ids[$group].'_page_'.sprintf('%02d',$i);
            $marks=implode(',',array_fill(0,count($fixtureIds),'?'));
            foreach(['log','steps','status','talk','session','user_config','user_control'] as $table)
                cbh_query('DELETE FROM '.cbh_table($table).' WHERE openid IN ('.$marks.')',$fixtureIds);
            cbh_query('DELETE FROM '.cbh_table('admin_audit').' WHERE target IN ('.$marks.')',$fixtureIds);
        """)
