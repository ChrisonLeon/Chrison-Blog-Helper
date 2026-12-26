<?php
function cbh_http_get($url,$timeout=10,&$errInfo=null) {
    list($raw,$status,$errInfo)=CbhSafeHttp::request($url,null,$timeout,1024*1024,false);
    return $status>=200&&$status<300?$raw:false;
}
function cbh_http_post_json($url,$payload,$timeout=10,&$errInfo=null) {
    list($raw,$status,$errInfo)=CbhSafeHttp::request($url,json_encode($payload,JSON_UNESCAPED_UNICODE),$timeout,1024*1024,cbh_cfg('security.allow_http',false)===true,(array)cbh_cfg('security.allowed_public_ports',[]));
    return $status>=200&&$status<300?$raw:false;
}
function cbh_wx_code2session($jsCode) {
    $appid = cbh_cfg('wx.appid');
    $secret = cbh_cfg('wx.appsecret');
    if (!$appid || !$secret) {
        cbh_fail(5000, '服务器未配置小程序 AppID/AppSecret');
    }
    $url = 'https://api.weixin.qq.com/sns/jscode2session?' . http_build_query([
        'appid' => $appid,
        'secret' => $secret,
        'js_code' => $jsCode,
        'grant_type' => 'authorization_code',
    ]);
    $start = microtime(true);
    $httpErr = '';
    $res = cbh_http_get($url, 10, $httpErr);
    cbh_write_log('debug', 'code2session', [
        'cost_ms' => (int)((microtime(true) - $start) * 1000),
        'success' => $res !== false,
    ]);
    $data = json_decode((string)$res, true);
    if (!is_array($data) || isset($data['errcode']) && $data['errcode'] != 0 || empty($data['openid'])) {
        $msg = is_array($data) ? ('errcode=' . ($data['errcode'] ?? '-') . ' errmsg=' . ($data['errmsg'] ?? '')) : '响应异常';
        cbh_fail(4002, '微信登录失败：' . $msg);
    }
    return $data; // ['openid'=>, 'session_key'=>, 'unionid'=>?]
}

// 解密微信运动等加密数据（AES-128-CBC，密钥为 session_key）
// 返回 [true, 数组] 或 [false, 错误信息]
function cbh_wx_decrypt($sessionKey, $encryptedData, $iv) {
    $key = base64_decode((string)$sessionKey, true);
    $enc = base64_decode((string)$encryptedData, true);
    $ivRaw = base64_decode((string)$iv, true);
    // session_key 为 16 字节 AES-128 密钥（base64 后 24 字符）
    if ($key === false || strlen($key) !== 16 || $enc === false || $ivRaw === false || strlen($ivRaw) !== 16 || strlen($enc)>262144) {
        return [false, '加密数据格式不正确'];
    }
    $plain = openssl_decrypt($enc, 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $ivRaw);
    if ($plain === false) {
        return [false, '解密失败：session_key 已过期或不匹配'];
    }
    $data = json_decode($plain, true);
    if (!is_array($data) || !isset($data['watermark']['appid'])) {
        return [false, '解密结果异常'];
    }
    if ($data['watermark']['appid'] !== cbh_cfg('wx.appid')) {
        return [false, '数据水印校验失败'];
    }
    return [true, $data];
}

// ---------------------------------------------------------------------------
// 用户博客配置（openid 唯一，一条记录，修改即更新）
// ---------------------------------------------------------------------------
