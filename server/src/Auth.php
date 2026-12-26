<?php
function cbh_api_login() {
    $code = cbh_param('code');
    if ($code === '') {
        cbh_fail(4001, '缺少 code 参数');
    }
    $wx = cbh_wx_code2session($code);
    $openid = (string)$wx['openid'];
    $sessionKey = (string)($wx['session_key'] ?? '');
    if ($sessionKey === '') {
        cbh_fail(4002, '微信未返回 session_key，无法解密运动数据');
    }
    $token = cbh_create_session($openid, $sessionKey);
    cbh_log_write($openid, 'login', ['ok' => true], '', '', 1);
    cbh_ok(['token' => $token, 'openid' => $openid]);
}
