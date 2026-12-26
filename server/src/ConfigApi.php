<?php
function cbh_api_config_get() {
    $sess = cbh_require_session();
    $config = cbh_get_user_config($sess['openid']);
    if (!$config) {
        cbh_fail(4004, '尚未配置');
    }
    cbh_ok([
        'openid' => $sess['openid'],
        'blogType' => (string)$config['blog_type'],
        'siteUrl' => (string)$config['site_url'],
        'apiUrl' => (string)$config['api_url'],
        'secret' => (string)$config['secret'],
    ]);
}
function cbh_api_config_save() {
    $sess = cbh_require_session();
    $openid = $sess['openid'];

    $blogType = cbh_param('blogType', 'typecho');
    $siteUrl = cbh_param('siteUrl');
    $apiUrl = cbh_param('apiUrl');
    $secret = cbh_param('secret');

    if (!in_array($blogType, ['typecho', 'wordpress', 'springboot', 'other'], true)) {
        cbh_fail(4001, '博客类型不合法');
    }
    foreach (['siteUrl' => $siteUrl, 'apiUrl' => $apiUrl] as $name => $url) {
        if ($url === '' || strlen($url)>255 || !filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i',$url)) {
            cbh_fail(4001, $name === 'siteUrl' ? '博客主页地址不合法' : '博客接口地址不合法');
        }
        if (stripos($url, 'http://') === 0 && cbh_cfg('security.allow_http', false) !== true) {
            cbh_fail(4001, ($name === 'siteUrl' ? '主页地址' : '接口地址') . '建议使用 https://，如确需 http 请在服务器配置中开启 allow_http');
        }
    }
    if (!cbh_public_url($apiUrl)) cbh_fail(4001,'博客接口地址不允许访问或无法解析');
    if (strlen($secret) < 6 || strlen($secret) > 128) {
        cbh_fail(4001, '授权密令长度需在 6-128 位之间');
    }

    cbh_query(
        'INSERT INTO ' . cbh_table('user_config') . ' (openid, blog_type, site_url, api_url, secret, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, NOW(), NOW())
         ON DUPLICATE KEY UPDATE blog_type = VALUES(blog_type), site_url = VALUES(site_url),
                                 api_url = VALUES(api_url), secret = VALUES(secret), updated_at = NOW()',
        [$openid, $blogType, $siteUrl, $apiUrl, $secret]
    );
    cbh_log_write($openid, 'config/save', ['blogType' => $blogType], $apiUrl, '', 1);
    cbh_ok(['saved' => true]);
}
function cbh_api_config_test() {
    $sess = cbh_require_session();
    $openid = $sess['openid'];
    $config = cbh_get_user_config($openid);
    if (!cbh_config_ready($config)) {
        cbh_fail(4003, '请先填写并保存接口地址与授权密令');
    }
    list($ok, $msg, $raw) = cbh_forward_to_blog($openid, $config, 'ping', '', []);
    cbh_log_write($openid, 'config/test', [], $config['api_url'], $raw, $ok);
    if (!$ok) {
        cbh_fail(5003, '博客接口连通失败：' . $msg);
    }
    cbh_ok(['pong' => $msg]);
}
