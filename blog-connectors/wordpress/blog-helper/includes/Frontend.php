<?php
if(!defined('ABSPATH'))exit;
function blog_helper_status_icon_url($emoji_id)
{
    $id = trim((string)$emoji_id);
    if ($id === '' || $id === 'emoji') {
        return '';
    }
    $code = strpos($id, '-') !== false ? substr($id, strrpos($id, '-') + 1) : $id;
    if (!preg_match('/^[a-z0-9]+$/', $code)) {
        return '';
    }
    $path = plugin_dir_path(BLOG_HELPER_FILE) . 'assets/status/' . $code . '.png';
    if (!is_file($path)) {
        return '';
    }
    return plugins_url('assets/status/' . $code . '.png', BLOG_HELPER_FILE);
}

/**
 * 最新一条步数记录（$openid 传空则取全站最新）
 */
function blog_helper_get_latest_steps($openid = '')
{
    global $wpdb;
    $table = $wpdb->prefix . 'blog_helper_wechat';
    if ($openid !== '') {
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE openid = %s ORDER BY created DESC LIMIT 1", $openid), ARRAY_A);
    } else {
        $row = $wpdb->get_row("SELECT * FROM {$table} ORDER BY created DESC LIMIT 1", ARRAY_A);
    }
    return $row ? $row : null;
}

/**
 * 最新一条心情状态（含 icon_url）
 */
function blog_helper_get_latest_status($openid = '')
{
    global $wpdb;
    $table = $wpdb->prefix . 'blog_helper_status';
    if ($openid !== '') {
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE openid = %s ORDER BY created DESC LIMIT 1", $openid), ARRAY_A);
    } else {
        $row = $wpdb->get_row("SELECT * FROM {$table} ORDER BY created DESC LIMIT 1", ARRAY_A);
    }
    if ($row) {
        $row['icon_url'] = blog_helper_status_icon_url($row['emoji_id']);
    }
    return $row ? $row : null;
}

// [blog_helper_steps label="今天走了" unit="步" show_date="yes" openid=""]
add_shortcode('blog_helper_steps', function ($atts) {
    $a = shortcode_atts([
        'label' => '今天走了',
        'unit' => '步',
        'show_date' => 'yes',
        'openid' => '',
    ], $atts, 'blog_helper_steps');
    $row = blog_helper_get_latest_steps($a['openid']);
    if (!$row) {
        return '';
    }
    $out = esc_html($a['label']) . ' <strong style="font-size:1.4em">' . (int)$row['steps'] . '</strong> ' . esc_html($a['unit']);
    if ($a['show_date'] === 'yes') {
        $out .= ' <span style="color:#999;font-size:0.85em">' . esc_html($row['created']) . '</span>';
    }
    return '<span class="blog-helper-steps">' . $out . '</span>';
});

// [blog_helper_status size="40" show_name="yes" openid=""]
add_shortcode('blog_helper_status', function ($atts) {
    $a = shortcode_atts([
        'size' => 40,
        'show_name' => 'yes',
        'openid' => '',
    ], $atts, 'blog_helper_status');
    $row = blog_helper_get_latest_status($a['openid']);
    if (!$row) {
        return '';
    }
    $size = max(20, (int)$a['size']);
    $inner = '';
    if ($row['emoji_id'] === 'emoji' && $row['emoji'] !== '') {
        // emoji 推送：直接渲染 emoji 字符
        $inner = '<span style="font-size:' . ($size + 6) . 'px;line-height:1">' . esc_html($row['emoji']) . '</span>';
    } elseif ($row['icon_url'] !== '') {
        // 白色线稿图标：衬深色圆角底
        $inner = '<img src="' . esc_url($row['icon_url']) . '" alt="' . esc_attr($row['emoji_name']) . '"'
            . ' style="width:' . $size . 'px;height:' . $size . 'px;background:#2F353D;border-radius:24%;padding:' . round($size * 0.12) . 'px;box-sizing:border-box;vertical-align:middle" />';
    } else {
        $inner = '<span style="font-size:' . ($size - 6) . 'px">' . esc_html($row['emoji_name']) . '</span>';
    }
    $out = '<span style="display:inline-flex;align-items:center;gap:8px">' . $inner;
    if ($a['show_name'] === 'yes' && $row['emoji_name'] !== '') {
        $out .= '<span style="font-weight:600">' . esc_html($row['emoji_name']) . '</span>';
    }
    if ($row['custom_text'] !== '') {
        $out .= '<span style="color:#666">' . esc_html($row['custom_text']) . '</span>';
    }
    $out .= '</span>';
    return '<span class="blog-helper-status">' . $out . '</span>';
});

// ---------------------------------------------------------------------------
// 设置页：设置 → Blog Helper
// ---------------------------------------------------------------------------
