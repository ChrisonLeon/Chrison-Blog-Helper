<?php
function cbh_api_talk_upload() {
    $sess = cbh_require_session();
    $stored = cbh_store_upload(isset($_FILES['file']) ? $_FILES['file'] : null);
    if ($stored === null) {
        cbh_fail(4001, '图片上传失败：仅支持 jpg/png/webp/gif，单张不超过 10MB');
    }
    try {
        cbh_query('INSERT INTO '.cbh_table('upload_owner').' (path,openid,bytes,created_at) VALUES (?,?,?,NOW())',[$stored,$sess['openid'],filesize(cbh_uploads_dir().'/'.$stored)]);
    }catch(Throwable $e){@unlink(cbh_uploads_dir().'/'.$stored);throw $e;}
    $url = cbh_uploads_base() . '/' . $stored;
    cbh_log_write($sess['openid'], 'talk/upload', array('file' => $stored), $url, '', 1);
    cbh_ok(array('url' => $url));
}
function cbh_api_talk_push() {
    $sess = cbh_require_session();
    $openid = $sess['openid'];

    $title = mb_substr(cbh_param('title') !== '' ? cbh_param('title') : '未命名', 0, 100);
    $content = mb_substr(cbh_param('content'), 0, 1000);

    // 标签：数组或分隔字符串，最多 10 个，单个 ≤ 30 字
    $rawTags = cbh_input();
    $tags = array();
    if (isset($rawTags['tags']) && is_array($rawTags['tags'])) {
        $tags = $rawTags['tags'];
    } elseif (cbh_param('tags') !== '') {
        $tags = preg_split('/[\s、；;，,]+/u', cbh_param('tags'));
    }
    $tags = array_values(array_filter(array_map(function ($t) {
        return is_scalar($t)?mb_substr(trim((string)$t), 0, 30):'';
    }, $tags), function ($t) {
        return $t !== '';
    }));
    $tags = array_slice($tags, 0, 10);

    // 图片：必须是本服务器 uploads 目录的 URL，最多 9 张
    $rawImages = isset($rawTags['images']) && is_array($rawTags['images']) ? $rawTags['images'] : array();
    $base = cbh_uploads_base();
    $images = array();
    foreach ($rawImages as $u) {
        if(!is_string($u))continue;
        $u = trim($u);
        if ($u !== '' && strpos($u, $base . '/') === 0 && preg_match('#^[0-9]{6}/[a-f0-9]{16}\.(?:jpe?g|png|webp|gif)$#D',substr($u,strlen($base)+1)) && is_file(cbh_uploads_dir().'/'.substr($u,strlen($base)+1))) {
            $owner=cbh_fetch('SELECT openid FROM '.cbh_table('upload_owner').' WHERE path=?',[substr($u,strlen($base)+1)]);
            if(!$owner||$owner['openid']===$openid)$images[] = $u;
        }
    }
    $images = array_slice(array_values(array_unique($images)), 0, 9);

    $position = in_array(cbh_param('imagePosition', 'bottom'), array('top', 'bottom'), true)
        ? cbh_param('imagePosition', 'bottom') : 'bottom';
    $layout = in_array(cbh_param('imageLayout', 'none'), array('none', 'grid9', 'grid4', 'row', 'column'), true)
        ? cbh_param('imageLayout', 'none') : 'none';

    // 位置
    $locRaw = isset($rawTags['location']) && is_array($rawTags['location']) ? $rawTags['location'] : array();
    $locName = mb_substr(trim((string)($locRaw['name'] ?? '')), 0, 100);
    $locAddr = mb_substr(trim((string)($locRaw['address'] ?? '')), 0, 200);
    $locLat = is_numeric($locRaw['latitude'] ?? null) ? round((float)$locRaw['latitude'], 6) : null;
    $locLng = is_numeric($locRaw['longitude'] ?? null) ? round((float)$locRaw['longitude'], 6) : null;
    if ($locLat !== null && ($locLat < -90 || $locLat > 90)) {
        $locLat = null;
    }
    if ($locLng !== null && ($locLng < -180 || $locLng > 180)) {
        $locLng = null;
    }

    if ($content === '' && count($images) === 0) {
        cbh_fail(4001, '正文和图片至少一项');
    }

    $pushTime = date('Y-m-d H:i:s');
    cbh_query(
        'INSERT INTO ' . cbh_table('talk') . ' (openid, title, content, tags, images, image_position, image_layout,
            location_name, location_address, location_latitude, location_longitude, forward_status, forward_msg, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 3, ?, NOW())',
        array(
            $openid, $title, $content, mb_substr(implode(',', $tags),0,255), json_encode($images, JSON_UNESCAPED_UNICODE),
            $position, $layout, $locName, $locAddr, $locLat, $locLng, '尚未配置博客接口',
        )
    );
    $rowId = (int)cbh_db()->lastInsertId();

    // 转发（图片下载+发文耗时较长，超时放宽到 60 秒）
    $config = cbh_get_user_config($openid);
    $forwarded = false;
    $forwardMsg = '尚未配置博客接口，请到「我的」页配置';
    if (cbh_config_ready($config)) {
        list($forwarded, $forwardMsg, $raw) = cbh_forward_to_blog($openid, $config, 'storys', $title, array(
            'title' => $title,
            'content' => $content,
            'tags' => $tags,
            'images' => $images,
            'imagePosition' => $position,
            'imageLayout' => $layout,
            'location' => array(
                'name' => $locName,
                'address' => $locAddr,
                'latitude' => $locLat,
                'longitude' => $locLng,
            ),
        ), 60, $rowId);
        cbh_query(
            'UPDATE ' . cbh_table('talk') . ' SET forward_status = ?, forward_msg = ? WHERE id = ?',
            array($forwarded ? 1 : 2, $forwarded ? 'ok' : '转发未获得成功回执', $rowId)
        );
        cbh_log_write($openid, 'talk/push', array('title' => $title, 'images' => count($images)), $config['api_url'], $raw, $forwarded);
    } else {
        cbh_log_write($openid, 'talk/push', array('title' => $title, 'images' => count($images)), '', '未配置博客接口', 0);
    }

    cbh_ok(array(
        'pushTime' => $pushTime,
        'forwarded' => $forwarded,
        'forwardMsg' => $forwarded ? '' : $forwardMsg,
    ));
}
