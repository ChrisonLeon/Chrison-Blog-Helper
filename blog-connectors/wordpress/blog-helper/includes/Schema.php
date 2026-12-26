<?php
if(!defined('ABSPATH'))exit;
function blog_helper_activate()
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $prefix = $wpdb->prefix . 'blog_helper_';
    $charset = $wpdb->get_charset_collate();

    $sql = [];
    // 运动明细表
    $sql[] = "CREATE TABLE {$prefix}wechat (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        openid varchar(64) NOT NULL,
        steps int(10) unsigned NOT NULL DEFAULT 0,
        step_date date NOT NULL,
        created datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY idx_created (created),
        KEY idx_openid (openid)
    ) $charset";
    // 心情状态明细表
    $sql[] = "CREATE TABLE {$prefix}status (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        openid varchar(64) NOT NULL,
        emoji_id varchar(32) NOT NULL DEFAULT '',
        emoji_name varchar(32) NOT NULL DEFAULT '',
        emoji varchar(32) NOT NULL DEFAULT '',
        custom_text varchar(100) NOT NULL DEFAULT '',
        created datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY idx_created (created),
        KEY idx_openid (openid)
    ) $charset";
    // 日志表
    $sql[] = "CREATE TABLE {$prefix}log (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        openid varchar(64) NOT NULL DEFAULT '',
        action varchar(32) NOT NULL DEFAULT '',
        request_data text NULL,
        result tinyint(1) NOT NULL DEFAULT 0,
        created datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY idx_created (created)
    ) $charset";

    $sql[] = "CREATE TABLE {$prefix}receipt (
        request_key varchar(64) NOT NULL,
        fingerprint varchar(64) NOT NULL,
        response text NULL,
        created datetime NOT NULL,
        PRIMARY KEY  (request_key),
        KEY idx_created (created)
    ) $charset";
    foreach ($sql as $statement) {
        dbDelta($statement);
    }
    $required=['wechat'=>['id','openid','steps','step_date','created'],'status'=>['id','openid','emoji_id','emoji_name','emoji','custom_text','created'],'log'=>['id','openid','action','request_data','result','created'],'receipt'=>['request_key','fingerprint','response','created']];
    foreach($required as $suffix=>$columns){
        $name=$prefix.$suffix;
        if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($name)))!==$name)return false;
        $actual=$wpdb->get_col('SHOW COLUMNS FROM '. $name);
        foreach($columns as $column)if(!in_array($column,$actual,true))return false;
    }
    update_option('blog_helper_schema_version',BLOG_HELPER_VERSION,false);
    // 首次启用生成授权密钥
    $options = get_option('blog_helper_options', []);
    if (empty($options['secret_key'])) {
        $options['secret_key'] = wp_generate_password(32, false, false);
        update_option('blog_helper_options', $options);
    }
}
register_activation_hook(BLOG_HELPER_FILE, 'blog_helper_activate');
add_action('plugins_loaded',function(){if(get_option('blog_helper_schema_version')!==BLOG_HELPER_VERSION)blog_helper_activate();});

// 停用不删表，保留用户数据

