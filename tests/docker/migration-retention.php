<?php
// Only runs inside the disposable central test container. Every row/table is synthetic.
if(PHP_SAPI!=='cli')exit(1);
$prefix='cbh_mig_'.bin2hex(random_bytes(6)).'_';
putenv('CBH_MIGRATION_FIXTURE_PREFIX='.$prefix);
require '/var/www/html/core.php';
require '/var/www/html/src/Schema.php';
if(cbh_cfg('db.name')!=='cbh_test'||cbh_cfg('db.host')!=='db'||cbh_cfg('db.prefix')!==$prefix)throw new RuntimeException('Refusing non-fixture database');
function verify_fixture($ok,$message){if(!$ok)throw new RuntimeException($message);echo "PASS: $message\n";}
$legacy=['log','steps','status','user_config','session','talk'];
$openid='legacy_migration_fixture';
$db=cbh_db();
try {
    // Simulate the six original tables and one known earlier optional-column gap.
    foreach(CBH_TABLES_SQL as $key=>$ddl){
        if($key==='{p}user_config')$ddl=str_replace('last_push_at DATETIME NULL DEFAULT NULL,','',$ddl);
        $db->exec(str_replace('{p}',$prefix,$ddl));
    }
    $date='2025-01-02 03:04:05';
    $token=str_repeat('a',64);
    cbh_query('INSERT INTO '.cbh_table('log').' (openid,action,request_data,response_data,result,created_at) VALUES (?,?,?,?,?,?)',[$openid,'steps','{"fixture":true}','{"code":0}',1,$date]);
    cbh_query('INSERT INTO '.cbh_table('steps').' (openid,steps,step_date,forward_status,forward_msg,created_at) VALUES (?,?,?,?,?,?)',[$openid,2345,'2025-01-02',1,'old success',$date]);
    cbh_query('INSERT INTO '.cbh_table('status').' (openid,emoji_id,emoji_name,emoji,custom_text,created_at) VALUES (?,?,?,?,?,?)',[$openid,'xm','开心','😊','历史心情',$date]);
    cbh_query('INSERT INTO '.cbh_table('talk').' (openid,title,content,tags,images,location_name,created_at) VALUES (?,?,?,?,?,?,?)',[$openid,'历史说说','原始内容','旧标签','["/uploads/202501/fixture.png"]','历史地点',$date]);
    cbh_query('INSERT INTO '.cbh_table('session').' (openid,token,session_key,created_at,expires_at) VALUES (?,?,?,?,?)',[$openid,$token,base64_encode(str_repeat('x',16)),$date,'2037-01-01 00:00:00']);
    cbh_query('INSERT INTO '.cbh_table('user_config').' (openid,blog_type,site_url,api_url,secret,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',[$openid,'typecho','https://example.invalid','http://127.0.0.1','fixture-old-secret',$date,$date]);
    $before=[];
    foreach($legacy as $name)$before[$name]=cbh_query('SELECT * FROM '.cbh_table($name).' ORDER BY id')->fetchAll();
    // Populate the original 2027.0.0 pin table before an incremental migration.
    foreach(CBH_2027_TABLES as $ddl)if(strpos($ddl,'{p}blog_protocol (')!==false)$db->exec(str_replace('{p}',$prefix,$ddl));
    $config=cbh_get_user_config($openid);
    $other='legacy_pinned_fixture';
    cbh_query('INSERT INTO '.cbh_table('blog_protocol').' (openid,credential_hash,enabled_at) VALUES (?,?,NOW())',[$other,cbh_credential_hash($config)]);
    cbh_migrate();
    cbh_migrate();
    verify_fixture(cbh_protocol_for($other,$config)===2,'existing V2 pin migrated');
    cbh_record_protocol($other,$config,1);
    verify_fixture(cbh_protocol_for($other,$config)===2,'V2 pin is sticky');

    foreach($legacy as $name){
        $after=cbh_query('SELECT * FROM '.cbh_table($name).' ORDER BY id')->fetchAll();
        verify_fixture(count($after)===count($before[$name]),'legacy row count retained: '.$name);
        foreach($before[$name] as $i=>$row)verify_fixture(array_intersect_key($after[$i],$row)===$row,'legacy field values retained: '.$name);
    }
    verify_fixture(array_key_exists('last_push_at',cbh_get_user_config($openid)),'missing optional column added');
    verify_fixture((int)cbh_fetch('SELECT COUNT(*) AS n FROM '.cbh_table('schema_version'))['n']===2,'two migration versions recorded once each');

    // Real task workflow against an intentionally blocked destination: no external request.
    $config=cbh_get_user_config($openid);
    $businessId=(int)$before['status'][0]['id'];
    $result=cbh_task_create_and_send($openid,$config,'status','xm',['emojiId'=>'xm'],5,$businessId);
    verify_fixture($result[0]===false&&$result[3]===false,'private destination blocked before sending');
    $task=cbh_fetch('SELECT * FROM '.cbh_table('push_task').' WHERE openid=?',[$openid]);
    $id=(int)$task['id'];
    verify_fixture($task['state']==='blocked'&&(int)$task['attempts']===0&&(int)$task['protocol']===0,'blocked task recorded');
    cbh_retry_task($id);
    $getTask=function()use($id){return cbh_fetch('SELECT * FROM '.cbh_table('push_task').' WHERE id=?',[$id]);};
    verify_fixture($getTask()['state']==='blocked'&&(int)$getTask()['attempts']===0,'failed discovery remains blocked without a business attempt');
    cbh_query('UPDATE '.cbh_table('push_task')." SET state='uncertain' WHERE id=?",[$id]);
    verify_fixture(strpos(cbh_retry_task($id),'V1 已发送结果不确定')!==false&&(int)$getTask()['attempts']===0,'V1 uncertain task never resent');
    cbh_query('UPDATE '.cbh_table('push_task').' SET protocol=2 WHERE id=?',[$id]);
    verify_fixture(strpos(cbh_retry_task($id),'V2 安全探测失败')!==false&&(int)$getTask()['attempts']===0,'V2 retry blocked without verified probe');
    cbh_query('UPDATE '.cbh_table('user_config')." SET secret='changed-fixture-secret' WHERE openid=?",[$openid]);
    verify_fixture(strpos(cbh_retry_task($id),'配置已修改')!==false&&(int)$getTask()['attempts']===0,'changed binding rejects old task retry');
} finally {
    // Only the randomly generated test tables above, never the regular cbh_* tables.
    $rows=cbh_query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchAll();
    foreach($rows as $row){$name=$row['TABLE_NAME'];if(strpos($name,$prefix)===0&&preg_match('/^[A-Za-z0-9_]+$/D',$name))$db->exec('DROP TABLE `'.$name.'`');}
    putenv('CBH_MIGRATION_FIXTURE_PREFIX');
}
