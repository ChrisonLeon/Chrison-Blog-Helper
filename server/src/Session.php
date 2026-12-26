<?php
const CBH_SESSION_TTL = 2592000; // 30 天

function cbh_create_session($openid, $sessionKey) {
    cbh_check_user_control($openid);
    $token = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', time() + CBH_SESSION_TTL);
    cbh_query(
        'INSERT INTO ' . cbh_table('session') . ' (token, openid, session_key, created_at, expires_at)
         VALUES (?, ?, ?, NOW(), ?)
         ON DUPLICATE KEY UPDATE token = VALUES(token), session_key = VALUES(session_key),
                                 created_at = VALUES(created_at), expires_at = VALUES(expires_at)',
        [$token, $openid, $sessionKey, $expires]
    );
    return $token;
}

function cbh_require_session() {
    $token = cbh_param('token');
    if ($token === '') {
        cbh_fail(401, '缺少登录凭证，请重新进入小程序');
    }
    $row = cbh_fetch(
        'SELECT token, openid, session_key FROM ' . cbh_table('session') . '
         WHERE token = ? AND expires_at > NOW()',
        [$token]
    );
    if (!$row) {
        cbh_fail(401, '登录已失效，请重新进入小程序');
    }
    cbh_check_user_control($row['openid']);
    cbh_request_claim($row['openid']);
    return $row;
}

// ---------------------------------------------------------------------------
// 微信服务端接口
// ---------------------------------------------------------------------------
// $errInfo 以引用传出失败原因（cURL 错误码/错误串 + fopen 最后一条错误），成功时为 ''
