<?php
if(!defined('ABSPATH'))exit;
function blog_helper_substr($s,$start,$length){return function_exists('mb_substr')?mb_substr($s,$start,$length,'UTF-8'):wp_html_excerpt($s,$length,'');}
function blog_helper_save_steps($openid, $steps)
{
    global $wpdb;
    $table = $wpdb->prefix . 'blog_helper_wechat';
    $ok = $wpdb->insert($table, [
        'openid' => $openid,
        'steps' => $steps,
        'step_date' => current_time('Y-m-d'),
        'created' => current_time('mysql'),
    ]);
    if ($ok === false) {
        blog_helper_log($openid, 'steps', ['steps' => $steps], 0);
        return blog_helper_reply(500, '步数入库失败，请检查数据库');
    }
    blog_helper_log($openid, 'steps', ['steps' => $steps], 1);
    return blog_helper_reply(0, '步数同步成功');
}

function blog_helper_save_status($openid, $body)
{
    global $wpdb;
    $table = $wpdb->prefix . 'blog_helper_status';
    $row = [
        'openid' => $openid,
        'emoji_id' => blog_helper_substr(sanitize_text_field(wp_unslash(isset($body['emojiId']) ? $body['emojiId'] : '')), 0, 32),
        'emoji_name' => blog_helper_substr(sanitize_text_field(wp_unslash(isset($body['emojiName']) ? $body['emojiName'] : '')), 0, 32),
        'emoji' => blog_helper_substr((string)(isset($body['emoji']) ? $body['emoji'] : ''), 0, 32),
        'custom_text' => blog_helper_substr(sanitize_text_field(wp_unslash(isset($body['customText']) ? $body['customText'] : '')), 0, 100),
        'created' => current_time('mysql'),
    ];
    $ok = $wpdb->insert($table, $row);
    if ($ok === false) {
        blog_helper_log($openid, 'status', $row, 0);
        return blog_helper_reply(500, '状态入库失败，请检查数据库');
    }
    blog_helper_log($openid, 'status', $row, 1);
    return blog_helper_reply(0, '状态同步成功');
}

function blog_helper_log($openid, $action, $data, $result)
{
    global $wpdb;
    $wpdb->insert($wpdb->prefix . 'blog_helper_log', [
        'openid' => $openid,
        'action' => substr($action, 0, 32),
        'request_data' => wp_json_encode(array('fields'=>array_keys((array)$data))),
        'result' => $result ? 1 : 0,
        'created' => current_time('mysql'),
    ]);
}

