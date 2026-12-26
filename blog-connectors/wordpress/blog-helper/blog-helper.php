<?php
/**
 * Plugin Name: Blog Helper
 * Plugin URI: https://chrison.cn/work/520.html
 * Description: 一键接收「目的地-Destination博客助手」小程序的推送（微信运动步数 / 心情状态），自动建表存储。启用后到 设置 → Blog Helper 复制接口地址与授权密令，填入小程序即可完成对接。
 * Author: Chrison
 * Author URI: https://chrison.cn
 * Version: 2027.0.1
 * Requires PHP: 7.4
 * Requires at least: 5.5
 * Text Domain: blog-helper
 */

if (!defined('ABSPATH')) {
    exit;
}

define('BLOG_HELPER_VERSION', '2027.0.1');
define('BLOG_HELPER_FILE',__FILE__);
require_once __DIR__.'/includes/SafeHttp.php';
require_once __DIR__.'/includes/Protocol.php';
require_once __DIR__.'/includes/Receipt.php';

// ---------------------------------------------------------------------------
// 激活：创建三张数据表（日志表 / 运动明细表 / 心情状态明细表），无需手动连数据库
// ---------------------------------------------------------------------------
require_once __DIR__.'/includes/Schema.php';
require_once __DIR__.'/includes/Data.php';
require_once __DIR__.'/includes/Story.php';
require_once __DIR__.'/includes/Rest.php';
require_once __DIR__.'/includes/Frontend.php';
require_once __DIR__.'/includes/Settings.php';
