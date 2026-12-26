<?php
function cbh_api_steps_last() {
    $sess = cbh_require_session();
    cbh_ok(['lastPushTime' => cbh_last_push_time($sess['openid'])]);
}
function cbh_api_steps_sync() {
    $sess = cbh_require_session();
    $steps = cbh_extract_today_steps($sess['session_key']);
    cbh_ok([
        'steps' => $steps['step'],
        'stepDate' => date('Y-m-d', $steps['timestamp']),
        'lastPushTime' => cbh_last_push_time($sess['openid']),
    ]);
}
function cbh_api_steps_push() {
    $sess = cbh_require_session();
    $openid = $sess['openid'];
    $steps = cbh_extract_today_steps($sess['session_key']);
    $stepDate = date('Y-m-d', $steps['timestamp']);
    $pushTime = date('Y-m-d H:i:s');

    // 先入库（即使未配置博客也记录）
    $stmt = cbh_query(
        'INSERT INTO ' . cbh_table('steps') . ' (openid, steps, step_date, forward_status, forward_msg, created_at)
         VALUES (?, ?, ?, 3, ?, NOW())',
        [$openid, (int)$steps['step'], $stepDate, '尚未配置博客接口']
    );
    $rowId = (int)cbh_db()->lastInsertId();

    // 转发
    $config = cbh_get_user_config($openid);
    $forwarded = false;
    $forwardMsg = '尚未配置博客接口，请到「我的」页配置';
    if (cbh_config_ready($config)) {
        list($forwarded, $forwardMsg, $raw) = cbh_forward_to_blog($openid, $config, 'steps', (string)(int)$steps['step'], [
            'steps' => (int)$steps['step'],
        ], 10, $rowId);
        cbh_query(
            'UPDATE ' . cbh_table('steps') . ' SET forward_status = ?, forward_msg = ? WHERE id = ?',
            [$forwarded ? 1 : 2, $forwarded ? 'ok' : '转发未获得成功回执', $rowId]
        );
        cbh_log_write($openid, 'steps/push', ['steps' => (int)$steps['step']], $config['api_url'], $raw, $forwarded);
    } else {
        cbh_log_write($openid, 'steps/push', ['steps' => (int)$steps['step']], '', '未配置博客接口', 0);
    }

    cbh_touch_push_time($openid);
    cbh_ok([
        'steps' => (int)$steps['step'],
        'stepDate' => $stepDate,
        'pushTime' => $pushTime,
        'forwarded' => $forwarded,
        'forwardMsg' => $forwarded ? '' : $forwardMsg,
    ]);
}

function cbh_extract_today_steps($sessionKey) {
    $enc = cbh_param('encryptedData');
    $iv = cbh_param('iv');
    if ($enc === '' || $iv === '') {
        cbh_fail(4001, '缺少加密数据，请授权微信运动后重试');
    }
    list($ok, $data) = cbh_wx_decrypt($sessionKey, $enc, $iv);
    if (!$ok) {
        // 402：小程序收到后自动重新登录再重试
        cbh_fail(402, $data);
    }
    $list = isset($data['stepInfoList']) && is_array($data['stepInfoList']) ? $data['stepInfoList'] : [];
    if (!$list) {
        cbh_fail(4002, '微信运动数据为空，请确认已在微信中开启微信运动');
    }
    $today = end($list);
    return [
        'step' => (int)($today['step'] ?? 0),
        'timestamp' => (int)($today['timestamp'] ?? time()),
    ];
}
