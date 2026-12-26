<?php
// Disposable Typecho test database, never read production host/credentials.
if(getenv('CBH_TYPECHO_MYSQL')!=='1')throw new RuntimeException('Test-only config');
define('__TYPECHO_ROOT_DIR__',__DIR__);
define('__TYPECHO_PLUGIN_DIR__','/usr/plugins');
define('__TYPECHO_THEME_DIR__','/usr/themes');
define('__TYPECHO_ADMIN_DIR__','/admin/');
require_once __DIR__.'/var/Typecho/Common.php';
\Typecho\Common::init();
$db=new \Typecho\Db('Mysqli','typecho_');
$db->addServer(['host'=>'db','port'=>3306,'user'=>'cbh_wp_test','password'=>'isolated-test-password','database'=>'cbh_wp_test','charset'=>'utf8mb4','engine'=>'InnoDB'],\Typecho\Db::READ|\Typecho\Db::WRITE);
\Typecho\Db::set($db);
