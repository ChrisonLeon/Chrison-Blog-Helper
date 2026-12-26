<?php
if(!defined('ABSPATH'))exit;
add_action('rest_api_init', function () {
    register_rest_route('blog-helper/v1', '/push', [
        'methods' => ['POST', 'GET'],
        'callback' => 'blog_helper_handle_push',
        'permission_callback' => '__return_true',
    ]);
});

// The existing REST route /blog-helper/v1/push is unchanged; wire protocol is V2 only.
function blog_helper_handle_push(WP_REST_Request $request)
{
    if(strlen($request->get_body())>262144)return blog_helper_reply(4001,'请求体过大');
    $body = $request->get_json_params();
    // 浏览器直接访问（GET 或空请求体）：返回插件状态，方便确认部署是否成功
    if ($request->get_method()==='GET') {
        return blog_helper_reply(0, 'Blog Helper WordPress 插件运行正常', [
            'plugin' => 'BlogHelper-WordPress',
            'version' => BLOG_HELPER_VERSION,
            'protocols' => [2],
            'usage' => 'POST JSON {action:ping|steps|status,...}（由中央服务器转发调用）',
        ]);
    }
    if (!is_array($body) || $request->get_method()!=='POST') {
        return blog_helper_reply(400, '请求体不是合法JSON');
    }

    $action = isset($body['action']) && is_scalar($body['action']) ? trim((string)$body['action']) : '';
    $openid = isset($body['openid']) && is_scalar($body['openid']) ? trim((string)$body['openid']) : '';
    $timestamp = isset($body['timestamp']) && is_scalar($body['timestamp']) ? trim((string)$body['timestamp']) : '';
    $nonce = isset($body['nonce']) && is_scalar($body['nonce']) ? trim((string)$body['nonce']) : '';
    $sign = isset($body['sign']) && is_scalar($body['sign']) ? trim((string)$body['sign']) : '';

    if ($action === '' || $openid === '' || $sign === '') {
        return blog_helper_reply(4001, '参数异常（action/openid/sign 缺失）');
    }
    if (!preg_match('/^[A-Za-z0-9_-]{6,64}$/', $openid)) {
        return blog_helper_reply(4001, 'openid 格式异常');
    }
    if (!ctype_digit((string)$timestamp) || abs(time() - (int)$timestamp) > 300) {
        return blog_helper_reply(4002, '请求已过期，请校准服务器时间');
    }
    if (strlen($nonce) < 8 || strlen($nonce)>128 || !preg_match('/^[A-Za-z0-9_-]+$/D',$nonce)) {
        return blog_helper_reply(4001, 'nonce 参数异常');
    }

    $options = get_option('blog_helper_options', []);
    $secret = isset($options['secret_key']) ? (string)$options['secret_key'] : '';
    if (strlen($secret) < 16) {
        return blog_helper_reply(500, '插件未正确配置密钥，请到 设置 → Blog Helper 检查');
    }

    // Even ping must authenticate with V2. Legacy POST requests never reach business handlers.
    if(($body['protocol']??null)!==2)return blog_helper_reply(403,'本站仅接受 V2 协议',['protocols'=>[2]]);
    if(!CbhProtocol::validV2($body,$secret))return blog_helper_reply(403,'V2 签名校验失败',['protocols'=>[2]]);
    if(!in_array($action,['ping','steps','status','storys'],true))return blog_helper_reply(4004,'action 暂未开放');
    if($action==='steps'&&(!isset($body['steps'])||!is_numeric($body['steps'])||(int)$body['steps']<0))return blog_helper_reply(4001,'步数参数异常');
    $reservation=blog_helper_receipt_begin($body,$secret);
    if($reservation!==null)return $reservation;
    try {
    switch ($action) {
        case 'ping':
            return blog_helper_reply(0, 'pong', ['plugin' => 'BlogHelper-WordPress', 'version' => BLOG_HELPER_VERSION,'protocols'=>[2]]);
        case 'steps':
            return blog_helper_save_steps($openid, (int)$body['steps']);
        case 'status':
            return blog_helper_save_status($openid, $body);
        case 'storys':
            return blog_helper_save_storys($openid, $body);
    }
    return blog_helper_reply(4000, '未知错误');
    } catch(Throwable $e){return blog_helper_reply(500,'博客端处理失败，请检查服务器日志');}
}

function blog_helper_reply($code, $msg, $data = null)
{
    $resp = ['code' => $code, 'msg' => $msg];
    if ($data !== null) {
        $resp['data'] = $data;
    }
    $resp=blog_helper_receipt_complete($resp);
    $response = new WP_REST_Response($resp, 200);
    $response->header('Cache-Control','no-store');
    return $response;
}

// ---------------------------------------------------------------------------
// 前端调用：模板函数 + 短代码
// 图标说明：心情图标为白色线稿 PNG（插件内置 assets/status/），显示时需放在深色/彩色背景上
// ---------------------------------------------------------------------------

/**
 * emojiId → 内置图标 URL；规则：取最后一段（xqxf-mzz → mzz.png）；emoji / 空 → 返回空串
 */
