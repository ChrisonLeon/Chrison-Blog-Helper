<?php
function cbh_get_user_config($openid) {
    return cbh_fetch('SELECT * FROM ' . cbh_table('user_config') . ' WHERE openid = ?', [$openid]);
}

function cbh_config_ready($config) {
    return $config && $config['api_url'] !== '' && $config['secret'] !== '';
}

function cbh_last_push_time($openid) {
    $row = cbh_fetch('SELECT last_push_at FROM ' . cbh_table('user_config') . ' WHERE openid = ?', [$openid]);
    return ($row && $row['last_push_at']) ? $row['last_push_at'] : '';
}

function cbh_touch_push_time($openid) {
    cbh_query(
        'INSERT INTO ' . cbh_table('user_config') . ' (openid, created_at, updated_at, last_push_at)
         VALUES (?, NOW(), NOW(), NOW())
         ON DUPLICATE KEY UPDATE last_push_at = NOW(), updated_at = NOW()',
        [$openid]
    );
}

// ---------------------------------------------------------------------------
// 转发到用户博客
// 协议：POST JSON 到用户配置的 api_url
//   {action, openid, timestamp, nonce, ...业务字段, sign}
//   sign = sha256(action + openid + timestamp + nonce + keyfield + secret) 小写hex
//   keyfield：steps→步数字符串；status→emojiId；ping→空串
// 博客端返回：{"code":0,"msg":"ok"} 视为成功
// ---------------------------------------------------------------------------
