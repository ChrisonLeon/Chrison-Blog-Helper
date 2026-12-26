<?php
// Synthetic application history only; not a production backup or migration tool.
if(PHP_SAPI!=='cli'||getenv('CBH_DB_CHAIN_FIXTURE')!=='1')exit(1);
require '/var/www/html/src/Schema.php';
$op=$argv[1]??'';
$host=$argv[2]??'';
if(!in_array($op,['seed','snapshot'],true)||!in_array($host,['db57','db80','db84'],true))exit(2);
$db=new PDO('mysql:host='.$host.';dbname=cbh_test;charset=utf8mb4','cbh_test','isolated-test-password',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_STRINGIFY_FETCHES=>true,
]);
$tables=['log','steps','status','user_config','session','talk'];
function insert_row($db,$table,$row){
    $cols=array_keys($row);
    $s=$db->prepare('INSERT INTO cbh_'.$table.' ('.implode(',',$cols).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).')');
    $s->execute(array_values($row));
}
if($op==='seed'){
    if($host!=='db57')exit(3);
    // Explicit representative legacy collation. Production must preserve its actual collation.
    foreach(CBH_TABLES_SQL as $ddl)$db->exec(str_replace(['{p}','DEFAULT CHARSET=utf8mb4'],['cbh_','DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'],$ddl));
    $date='2025-01-02 03:04:05';$user='synthetic_chain_user';
    $base=['openid'=>$user,'created_at'=>$date];
    insert_row($db,'log',$base+['action'=>'status','request_data'=>'{"test":"历史"}','response_data'=>'{"code":0}','result'=>1]);
    insert_row($db,'steps',$base+['steps'=>2345,'step_date'=>'2025-01-02','forward_status'=>1,'forward_msg'=>'旧成功']);
    insert_row($db,'status',$base+['emoji_id'=>'xm','emoji_name'=>'开心','emoji'=>'😊','custom_text'=>'历史心情']);
    insert_row($db,'talk',$base+['title'=>'历史说说','content'=>"历史正文\n第二行 😊",'tags'=>'旧标签','images'=>'["https://wechat.example.invalid/uploads/202501/0123456789abcdef.png"]','location_name'=>'历史地点','location_latitude'=>'31.123456','location_longitude'=>'121.654321']);
    insert_row($db,'session',$base+['token'=>str_repeat('a',64),'session_key'=>base64_encode(str_repeat('x',16)),'expires_at'=>'2037-01-01 00:00:00']);
    insert_row($db,'user_config',$base+['blog_type'=>'typecho','site_url'=>'https://example.invalid','api_url'=>'https://example.invalid/push','secret'=>'synthetic-old-secret','updated_at'=>$date]);
    echo "Seeded six synthetic legacy tables\n";
    exit;
}
$out=['tables'=>[]];
foreach($tables as $name){
    $t='cbh_'.$name;
    $rows=$db->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll();
    if(count($rows)!==1)throw new RuntimeException('Unexpected synthetic row count: '.$t);
    $schema=$db->prepare('SELECT ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$schema->execute([$t]);
    $idx=$db->prepare('SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX');$idx->execute([$t]);
    $out['tables'][$name]=['count'=>count($rows),'rows_sha256'=>hash('sha256',json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),'table'=>$schema->fetch(),'indexes'=>$idx->fetchAll()];
}
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
