<?php
function cbh_respond($code, $msg, $data = null) {
    $resp = ['code' => $code, 'msg' => $msg];
    if ($data !== null) {
        $resp['data'] = $data;
    }
    $resp=cbh_request_complete($resp);
    // 统一记录每次返回（敏感字段已遮蔽）
    cbh_write_log('info', 'response', ['code'=>$code]);
    header('Cache-Control: no-store');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($resp, JSON_UNESCAPED_UNICODE);
    exit;
}

function cbh_ok($data = null) {
    cbh_respond(0, 'ok', $data);
}

function cbh_fail($code, $msg) {
    cbh_respond($code, $msg);
}

// ---------------------------------------------------------------------------
// 请求输入（JSON body 优先，兼容 form 提交）
// ---------------------------------------------------------------------------
function cbh_input() {
    static $input = null;
    if ($input === null) {
        $raw = file_get_contents('php://input',false,null,0,262145);
        $input = [];
        if ($raw) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $input = $decoded;
            }
        }
        if (!$input) {
            $input = $_POST;
        }
    }
    return $input;
}

function cbh_param($key, $default = '') {
    $input = cbh_input();
    return isset($input[$key]) && is_scalar($input[$key]) ? trim((string)$input[$key]) : $default;
}

// ---------------------------------------------------------------------------
// 数据库（PDO）
// ---------------------------------------------------------------------------
