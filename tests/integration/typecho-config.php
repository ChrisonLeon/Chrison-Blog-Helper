<?php
// Installed as config.inc.php inside an isolated official Typecho checkout.
define('__TYPECHO_ROOT_DIR__',__DIR__);
define('__TYPECHO_PLUGIN_DIR__','/usr/plugins');
define('__TYPECHO_THEME_DIR__','/usr/themes');
define('__TYPECHO_ADMIN_DIR__','/admin/');
require_once __DIR__.'/var/Typecho/Common.php';
\Typecho\Common::init();
$db=new \Typecho\Db('Pdo_SQLite','typecho_');
$db->addServer(['file'=>__DIR__.'/fixture.sqlite'],\Typecho\Db::READ|\Typecho\Db::WRITE);
\Typecho\Db::set($db);
