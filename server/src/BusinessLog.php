<?php
function cbh_log_write($openid, $action, $requestData, $forwardUrl = '', $responseData = '', $result = 0) {
    try {
        cbh_query(
            'INSERT INTO ' . cbh_table('log') . ' (openid, action, request_data, forward_url, response_data, result, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())',
            [
                $openid,
                $action,
                mb_substr(json_encode(['fields'=>array_keys((array)$requestData)], JSON_UNESCAPED_UNICODE),0,2000),
                mb_substr(cbh_safe_url_for_log($forwardUrl),0,255),
                '',
                $result ? 1 : 0,
            ]
        );
    } catch (Exception $e) {
        // 日志失败不影响主流程
    }
}
