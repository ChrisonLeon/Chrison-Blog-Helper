<?php
// Tests the real Typecho DB adapter, plugin class and frontend API against disposable tables.
$root=$argv[1]??'';$version=$argv[2]??'';
if(!$root||strpos($root,'.test-runtime')===false)exit(1);
require "$root/config.inc.php";
$pdo=new PDO('sqlite:'.$root.'/fixture.sqlite');
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE typecho_options (name VARCHAR(64),user INTEGER DEFAULT 0,value TEXT,PRIMARY KEY(name,user));
CREATE TABLE typecho_users (uid INTEGER PRIMARY KEY, `group` VARCHAR(32));
CREATE TABLE typecho_metas (mid INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT,slug TEXT,type TEXT,description TEXT,count INTEGER DEFAULT 0,`order` INTEGER DEFAULT 0,parent INTEGER DEFAULT 0);
CREATE TABLE typecho_contents (cid INTEGER PRIMARY KEY AUTOINCREMENT,title TEXT,slug TEXT,created INTEGER,modified INTEGER,text TEXT,authorId INTEGER,type TEXT,status TEXT,commentsNum INTEGER DEFAULT 0,allowComment INTEGER DEFAULT 0,allowPing INTEGER DEFAULT 0,allowFeed INTEGER DEFAULT 0,parent INTEGER DEFAULT 0);
CREATE TABLE typecho_relationships (cid INTEGER,mid INTEGER,PRIMARY KEY(cid,mid));
CREATE TABLE typecho_fields (cid INTEGER,name TEXT,type TEXT,str_value TEXT,int_value INTEGER,float_value REAL,PRIMARY KEY(cid,name));
INSERT INTO typecho_users VALUES(1,'administrator');
INSERT INTO typecho_metas(name,slug,type) VALUES('说说','talk','category');");
$ins=$pdo->prepare("INSERT INTO typecho_options(name,value)VALUES(?,?)");
foreach(['generator'=>'Typecho '.$version,'siteUrl'=>'http://127.0.0.1:18881','plugin:BlogHelper'=>serialize(['secret_key'=>'fixture-connector-secret-2027','storys_mid'=>1])] as $k=>$v)$ins->execute([$k,$v]);
require "$root/usr/plugins/BlogHelper/Plugin.php";
echo \TypechoPlugin\BlogHelper\Plugin::activate()."\n";
if(strpos(\TypechoPlugin\BlogHelper\Plugin::secretKey(),'fixture-connector-secret-2027')===false)throw new RuntimeException('Secret changed');
require "$root/usr/plugins/BlogHelper/Api.php";
if(\TypechoPlugin\BlogHelper\Api::iconCode('xqxf-xm')!=='xm')throw new RuntimeException('Icon API');
foreach(['wechat','status','log'] as $t) $pdo->query('SELECT * FROM typecho_blog_helper_'.$t);
