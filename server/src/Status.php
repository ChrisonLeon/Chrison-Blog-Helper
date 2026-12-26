<?php
function cbh_api_status_push() {
    $sess = cbh_require_session();
    $openid = $sess['openid'];

    $emojiId = mb_substr(cbh_param('emojiId'), 0, 32);
    $emojiName = mb_substr(cbh_param('emojiName'), 0, 32);
    $emoji = mb_substr(cbh_param('emoji'), 0, 32);
    $customText = mb_substr(cbh_param('customText'), 0, 100);

    if ($emojiId === '' && $emoji === '') {
        cbh_fail(4001, '缺少心情参数：emojiId / emoji 至少一个');
    }
    if ($emojiId === '') {
        $emojiId = 'emoji';
        $emojiName = $emojiName !== '' ? $emojiName : $emoji;
    }
    $pushTime = date('Y-m-d H:i:s');

    $stmt = cbh_query(
        'INSERT INTO ' . cbh_table('status') . ' (openid, emoji_id, emoji_name, emoji, custom_text, forward_status, forward_msg, created_at)
         VALUES (?, ?, ?, ?, ?, 3, ?, NOW())',
        [$openid, $emojiId, $emojiName, $emoji, $customText, '尚未配置博客接口']
    );
    $rowId = (int)cbh_db()->lastInsertId();

    $config = cbh_get_user_config($openid);
    $forwarded = false;
    $forwardMsg = '尚未配置博客接口，请到「我的」页配置';
    if (cbh_config_ready($config)) {
        list($forwarded, $forwardMsg, $raw) = cbh_forward_to_blog($openid, $config, 'status', $emojiId, [
            'emojiId' => $emojiId,
            'emojiName' => $emojiName,
            'emoji' => $emoji,
            'customText' => $customText,
        ], 10, $rowId);
        cbh_query(
            'UPDATE ' . cbh_table('status') . ' SET forward_status = ?, forward_msg = ? WHERE id = ?',
            [$forwarded ? 1 : 2, $forwarded ? 'ok' : '转发未获得成功回执', $rowId]
        );
        cbh_log_write($openid, 'status/push', compact('emojiId', 'emojiName', 'emoji', 'customText'), $config['api_url'], $raw, $forwarded);
    } else {
        cbh_log_write($openid, 'status/push', compact('emojiId', 'emojiName', 'emoji', 'customText'), '', '未配置博客接口', 0);
    }

    cbh_ok([
        'pushTime' => $pushTime,
        'forwarded' => $forwarded,
        'forwardMsg' => $forwarded ? '' : $forwardMsg,
    ]);
}
