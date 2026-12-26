<?php
if(!defined('ABSPATH'))exit;
// ---------------------------------------------------------------------------
// 说说发布（storys）：下载图片到媒体库本地化 → 发布为「说说分类ID」下的文章
// ---------------------------------------------------------------------------
function blog_helper_storys_html($layout, $imgs, $lightbox = true)
{
    if (empty($imgs)) {
        return '';
    }
    if ($layout === 'none') {
        $parts = array();
        foreach ($imgs as $im) {
            $imgTag = '<img src="' . esc_url($im['url']) . '" alt="" />';
            $parts[] = '<p>' . ($lightbox
                ? '<a class="chrison_image_a" href="' . esc_url($im['url']) . '" target="_blank" rel="noopener">' . $imgTag . '</a>'
                : $imgTag) . '</p>';
        }
        return implode("\n", $parts);
    }
    $wrapMap = array(
        'grid9' => array('chrison_grid_9', 'chrison_grid_item'),
        'grid4' => array('chrison_grid_4', 'chrison_grid_item'),
        'row' => array('chrison_row', 'chrison_row_item'),
        'column' => array('chrison_column', 'chrison_column_item'),
    );
    list($wrap, $item) = $wrapMap[$layout];
    $html = '<div class="' . $wrap . '">';
    foreach ($imgs as $im) {
        $imgTag = '<img src="' . esc_url($im['url']) . '" alt="" />';
        $html .= '<div class="' . $item . '">'
            . ($lightbox
                ? '<a class="chrison_image_a" href="' . esc_url($im['url']) . '" target="_blank" rel="noopener">' . $imgTag . '</a>'
                : $imgTag)
            . '</div>';
    }
    $html .= '</div>';
    // 注意：不内联 <style> —— 推送走未登录 REST 请求，wp_insert_post 会经 KSES 剥离 <style>；
    // 宫格 CSS 由 blog_helper_grid_css() 在前端按需输出
    return $html;
}

/**
 * 受限抓取说说图片原始数据（保留顺序、大小和总耗时上限）
 */
function blog_helper_fetch_images(array $urls)
{
    $out=array();
    foreach(CbhSafeHttp::images($urls,true) as $data){
        $ext=CbhSafeHttp::imageType($data);
        if($ext)$out[]=array('name'=>bin2hex(random_bytes(12)).'.'.$ext,'data'=>$data);
    }
    return $out;
}

/** 宫格排版 CSS（前端输出用，与小程序所选布局对应） */
function blog_helper_grid_css()
{
    return '.chrison_grid_9,.chrison_grid_4,.chrison_row,.chrison_column{display:flex;flex-wrap:wrap;gap:4px;margin:12px 0}'
        . '.chrison_grid_9 .chrison_grid_item,.chrison_grid_4 .chrison_grid_item{width:calc((100% - 8px)/3);padding-top:calc((100% - 8px)/3*0.66);position:relative;overflow:hidden}'
        . '.chrison_grid_4 .chrison_grid_item{width:calc((100% - 4px)/2);padding-top:calc((100% - 4px)/2*0.66)}'
        . '.chrison_grid_9 .chrison_grid_item img,.chrison_grid_4 .chrison_grid_item img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}'
        . '.chrison_grid_item .chrison_image_a{position:absolute;inset:0;display:block}'
        . '.chrison_row .chrison_row_item{flex:1 1 100%}.chrison_row .chrison_row_item img{width:100%;display:block}'
        . '.chrison_column .chrison_column_item{flex:1 1 30%;min-width:120px}.chrison_column .chrison_column_item img{width:100%;display:block}'
        . '.chrison_row_item .chrison_image_a,.chrison_column_item .chrison_image_a{display:block}';
}

// 文章详情含说说排版类名时，前端注入宫格 CSS（KSES 会剥离内容里的 <style>，故由插件输出）
add_action('wp_head', function () {
    if (!is_singular('post')) {
        return;
    }
    $post = get_post();
    if (!$post || !preg_match('/chrison_(?:grid_|row|column)/',(string)$post->post_content)) {
        return;
    }
    echo '<style id="blog-helper-grid">' . blog_helper_grid_css() . '</style>' . "\n";
});

function blog_helper_save_storys($openid, $body)
{
    $options = get_option('blog_helper_options', array());
    $mid = isset($options['storys_mid']) ? absint($options['storys_mid']) : 0;
    if ($mid <= 0 || !($category=get_term($mid, 'category')) || is_wp_error($category)) {
        return blog_helper_reply(4005, '请先在 设置 → Blog Helper 配置有效的「说说分类ID」');
    }

    $author=isset($options['storys_author'])?absint($options['storys_author']):1;
    if(!get_user_by('id',$author)||!user_can($author,'publish_posts'))return blog_helper_reply(4005,'说说发布作者不存在或无发布权限');
    // 基础字段
    $title = isset($body['title']) ? trim((string)$body['title']) : '';
    if ($title === '') {
        $title = '未命名';
    }
    $title = blog_helper_substr(sanitize_text_field($title), 0, 100);
    $content = isset($body['content']) ? blog_helper_substr(sanitize_textarea_field((string)$body['content']), 0, 2000) : '';

    // 标签
    $tags = array();
    if (isset($body['tags']) && is_array($body['tags'])) {
        foreach ($body['tags'] as $t) {
            $t = blog_helper_substr(sanitize_text_field((string)$t), 0, 30);
            if ($t !== '') {
                $tags[] = $t;
            }
        }
    } elseif (!empty($body['tags'])) {
        foreach (preg_split('/[\s、；;，,]+/u', (string)$body['tags']) as $t) {
            $t = blog_helper_substr(sanitize_text_field($t), 0, 30);
            if ($t !== '') {
                $tags[] = $t;
            }
        }
    }
    $tags = array_slice(array_values(array_unique($tags)), 0, 10);

    // 图片 URL（仅 http/https，最多 9 张）
    $urls = array();
    if (isset($body['images']) && is_array($body['images'])) {
        foreach ($body['images'] as $u) {
            $u = esc_url_raw((string)$u);
            if ($u !== '' && preg_match('#^https?://#i', $u)) {
                $urls[] = $u;
            }
        }
    }
    $urls = array_slice(array_values(array_unique($urls)), 0, 9);

    $position = in_array(isset($body['imagePosition']) ? $body['imagePosition'] : 'bottom', array('top', 'bottom'), true)
        ? $body['imagePosition'] : 'bottom';
    $layout = in_array(isset($body['imageLayout']) ? $body['imageLayout'] : 'none', array('none', 'grid9', 'grid4', 'row', 'column'), true)
        ? $body['imageLayout'] : 'none';
    $lightbox = !isset($options['lightbox']) || !empty($options['lightbox']);

    $loc = isset($body['location']) && is_array($body['location']) ? $body['location'] : array();
    $locName = isset($loc['name']) ? blog_helper_substr(sanitize_text_field((string)$loc['name']), 0, 100) : '';
    $locAddr = isset($loc['address']) ? blog_helper_substr(sanitize_text_field((string)$loc['address']), 0, 200) : '';
    $locLat = isset($loc['latitude']) && is_numeric($loc['latitude']) ? (float)$loc['latitude'] : null;
    $locLng = isset($loc['longitude']) && is_numeric($loc['longitude']) ? (float)$loc['longitude'] : null;
    if ($locLat !== null && ($locLat < -90 || $locLat > 90)) {
        $locLat = null;
    }
    if ($locLng !== null && ($locLng < -180 || $locLng > 180)) {
        $locLng = null;
    }

    // 图片并行下载到媒体库本地化（curl_multi，9 张同时拉取，单张超时 12 秒）
    if (!empty($urls)) {
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }
    $imgs = array();
    foreach (blog_helper_fetch_images($urls) as $imgData) {
        $tmp = tempnam(get_temp_dir(), 'bh');
        if (!$tmp || file_put_contents($tmp, $imgData['data']) === false) {
            if($tmp)@unlink($tmp);
            continue;
        }
        // wp_handle_sideload 第一参数为按引用传递，必须先赋值变量（字面量直接传在 PHP8 是致命错误）
        $file_array = array('name' => $imgData['name'], 'tmp_name' => $tmp);
        $file = wp_handle_sideload($file_array, array('test_form' => false));
        if (!empty($file['error'])) {
            @unlink($tmp);
            continue;
        }
        $attId = wp_insert_attachment(array(
            'post_mime_type' => $file['type'],
            'post_title' => sanitize_title(pathinfo($imgData['name'], PATHINFO_FILENAME)),
            'post_status' => 'inherit',
        ), $file['file'], 0, true);
        if ($attId && !is_wp_error($attId)) {
            wp_update_attachment_metadata($attId, wp_generate_attachment_metadata($attId, $file['file']));
            $imgs[] = array('url' => wp_get_attachment_url($attId), 'id' => $attId);
        }else{@unlink($file['file']);}
    }

    if($content===''&&!$imgs)return blog_helper_reply(4001,'正文和有效图片至少一项');
    // 组装正文
    $block = blog_helper_storys_html($layout, $imgs, $lightbox);
    $contentHtml = $position === 'top'
        ? $block . "\n\n" . wp_kses_post($content)
        : wp_kses_post($content) . ($block !== '' ? "\n\n" . $block : '');

    $postId = wp_insert_post(array(
        'post_title' => $title,
        'post_content' => $contentHtml,
        'post_status' => 'publish',
        'post_type' => 'post',
        'post_author' => $author,
        'post_category' => array($mid),
        'comment_status' => 'open',
    ), true);
    if (!$postId || is_wp_error($postId)) {
        foreach($imgs as $im)wp_delete_attachment($im['id'],true);
        return blog_helper_reply(500, '文章创建失败，请检查博客配置');
    }
    wp_set_post_tags($postId,$tags,false);
    foreach($imgs as $im)wp_update_post(array('ID'=>$im['id'],'post_parent'=>$postId));

    // 来源与位置 meta
    update_post_meta($postId, 'chrison_via', '微信小程序');
    if ($locName !== '') {
        update_post_meta($postId, 'chrison_location_name', $locName);
    }
    if ($locAddr !== '') {
        update_post_meta($postId, 'chrison_location_address', $locAddr);
    }
    if ($locLat !== null) {
        update_post_meta($postId, 'chrison_location_latitude', (string)$locLat);
    }
    if ($locLng !== null) {
        update_post_meta($postId, 'chrison_location_longitude', (string)$locLng);
    }

    blog_helper_log($openid, 'storys', array('title' => $title, 'images' => count($imgs)), 1);
    return blog_helper_reply(0, '发布成功', array('post_id' => $postId));
}

