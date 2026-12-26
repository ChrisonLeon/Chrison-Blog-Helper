<?php
// Use the actual official Typecho Mysqli adapter and a dedicated MariaDB schema fixture.
if(PHP_SAPI!=='cli'||getenv('CBH_TYPECHO_MYSQL')!=='1')exit(2);
$root=$argv[1]??'';$version=$argv[2]??'';$phase=$argv[3]??'setup';
if(strpos($root,'/opt/cbh-test/.test-runtime/typecho-mysql-')!==0)exit(2);
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$conn=new mysqli('db','cbh_wp_test','isolated-test-password','cbh_wp_test',3306);
$conn->set_charset('utf8mb4');
if($phase==='verify'){
    $expected=(int)($argv[4]??0);
    $count=function($sql)use($conn){return (int)$conn->query($sql)->fetch_row()[0];};
    foreach(['wechat','status'] as $table)if($count('SELECT COUNT(*) FROM typecho_blog_helper_'.$table)!==$expected)throw new RuntimeException('Unexpected '.$table.' row count');
    if($count("SELECT COUNT(*) FROM typecho_contents WHERE type='post' AND status='publish' AND authorId=1")!==$expected)throw new RuntimeException('Unexpected posts or author');
    if($count("SELECT COUNT(*) FROM typecho_relationships r JOIN typecho_metas m ON r.mid=m.mid WHERE m.type='category' AND m.mid=1")!==$expected)throw new RuntimeException('Unexpected category relations');
    if($count("SELECT COUNT(*) FROM typecho_relationships r JOIN typecho_metas m ON r.mid=m.mid WHERE m.type='tag' AND m.name='fixture'")!==$expected)throw new RuntimeException('Unexpected tag relations');
    echo "PASS Typecho MariaDB row counts, author, category and tag\n";exit;
}
if($phase!=='setup')exit(2);
$sqls=[
 'CREATE TABLE typecho_options (name VARCHAR(64) NOT NULL,`user` INT NOT NULL DEFAULT 0,value TEXT,PRIMARY KEY(name,`user`))',
 'CREATE TABLE typecho_users (uid INT PRIMARY KEY,`group` VARCHAR(32))',
 'CREATE TABLE typecho_metas (mid INT PRIMARY KEY AUTO_INCREMENT,name VARCHAR(100),slug VARCHAR(100),type VARCHAR(32),description TEXT,count INT DEFAULT 0,`order` INT DEFAULT 0,parent INT DEFAULT 0)',
 'CREATE TABLE typecho_contents (cid INT PRIMARY KEY AUTO_INCREMENT,title VARCHAR(200),slug VARCHAR(200),created INT,modified INT,text TEXT,authorId INT,type VARCHAR(32),status VARCHAR(32),commentsNum INT DEFAULT 0,allowComment INT DEFAULT 0,allowPing INT DEFAULT 0,allowFeed INT DEFAULT 0,parent INT DEFAULT 0)',
 'CREATE TABLE typecho_relationships (cid INT,mid INT,PRIMARY KEY(cid,mid))',
 'CREATE TABLE typecho_fields (cid INT,name VARCHAR(100),type VARCHAR(32),str_value TEXT,int_value INT,float_value DOUBLE,PRIMARY KEY(cid,name))',
];
foreach($sqls as $sql)$conn->query($sql.' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$conn->query("INSERT INTO typecho_users VALUES (1,'administrator')");
$conn->query("INSERT INTO typecho_metas(name,slug,type) VALUES ('说说','talk','category')");
$stmt=$conn->prepare('INSERT INTO typecho_options(name,value) VALUES (?,?)');
foreach(['generator'=>'Typecho '.$version,'siteUrl'=>'http://127.0.0.1:18881','plugin:BlogHelper'=>serialize(['secret_key'=>'fixture-connector-secret-2027','storys_mid'=>1])] as $k=>$v){$stmt->bind_param('ss',$k,$v);$stmt->execute();}
$stmt->close();
require "$root/config.inc.php";
echo 'Typecho real adapter: '.\Typecho\Db::get()->getAdapterName().'; MariaDB: '.$conn->server_info."\n";
require "$root/usr/plugins/BlogHelper/Plugin.php";
echo \TypechoPlugin\BlogHelper\Plugin::activate()."\n";
if(\TypechoPlugin\BlogHelper\Plugin::secretKey()!=='fixture-connector-secret-2027')throw new RuntimeException('Secret changed');
foreach(['wechat','status','log'] as $t)$conn->query('SELECT * FROM typecho_blog_helper_'.$t);
