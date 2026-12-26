<?php
function bh_slug($text)
{
    $text = trim((string)$text);
    if ($text === '') {
        return '';
    }
    if (class_exists('\Typecho\Common') && method_exists('\Typecho\Common', 'slugName')) {
        return \Typecho\Common::slugName($text);
    }
    $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $text));
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : md5($text);
}

// 受限下载远程图片到 Typecho 上传目录（最多 9 张，限制大小及总耗时）
// 返回附件信息数组（保持传入顺序）；单张失败自动跳过
function bh_fetch_images(array $urls)
{
    $raw=CbhSafeHttp::images($urls,true);
    $root=defined('__TYPECHO_ROOT_DIR__')?__TYPECHO_ROOT_DIR__:dirname(__DIR__,4);
    $sub=date('Ym');$dir=$root.'/usr/uploads/'.$sub;
    if(!is_dir($dir)&&!@mkdir($dir,0755,true)&&!is_dir($dir))return array();
    $out=array();
    foreach($raw as $data){
        $ext=CbhSafeHttp::imageType($data);if(!$ext)continue;
        $name=bin2hex(random_bytes(12)).'.'.$ext;
        if(@file_put_contents($dir.'/'.$name,$data,LOCK_EX)===false)continue;
        $out[]=array('name'=>$name,'path'=>'/usr/uploads/'.$sub.'/'.$name,'size'=>strlen($data),'mime'=>'image/'.($ext==='jpg'?'jpeg':$ext));
    }
    return $out;
}

// 按布局生成图片 HTML（none 为 markdown 原图；其余带排版类名，主题可自定义样式）
function bh_storys_html($layout, $imgs, $lightbox = '1')
{
    if (!$imgs) {
        return '';
    }
    $lightboxOn = ($lightbox === '1' || $lightbox === 1 || $lightbox === true);
    if ($layout === 'none') {
        $parts = array();
        foreach ($imgs as $im) {
            $parts[] = $lightboxOn
                ? '[![' . $im['name'] . '](' . $im['path'] . ')](' . $im['path'] . ')'
                : '![' . $im['name'] . '](' . $im['path'] . ')';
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
        $imgTag = '<img src="' . $im['path'] . '" alt="' . $im['name'] . '" />';
        $html .= '<div class="' . $item . '">'
            . ($lightboxOn
                ? '<a class="chrison_image_a" href="' . $im['path'] . '" target="_blank" rel="noopener">' . $imgTag . '</a>'
                : $imgTag)
            . '</div>';
    }
    $html .= '</div>';
    // !!! 为 Typecho markdown 的原样输出标记：裸 <style> 会被解析器吞掉，必须包裹（与官方旧插件一致）
    $style = '!!!'
        . "\n<style>"
        . '.chrison_grid_9,.chrison_grid_4,.chrison_row,.chrison_column{display:flex;flex-wrap:wrap;gap:4px;margin:12px 0}'
        . '.chrison_grid_9 .chrison_grid_item,.chrison_grid_4 .chrison_grid_item{width:calc((100% - 8px)/3);padding-top:calc((100% - 8px)/3*0.66);position:relative;overflow:hidden}'
        . '.chrison_grid_4 .chrison_grid_item{width:calc((100% - 4px)/2);padding-top:calc((100% - 4px)/2*0.66)}'
        . '.chrison_grid_9 .chrison_grid_item img,.chrison_grid_4 .chrison_grid_item img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}'
        . '.chrison_grid_item .chrison_image_a{position:absolute;inset:0;display:block}'
        . '.chrison_row .chrison_row_item{flex:1 1 100%}.chrison_row .chrison_row_item img{width:100%;display:block}'
        . '.chrison_column .chrison_column_item{flex:1 1 30%;min-width:120px}.chrison_column .chrison_column_item img{width:100%;display:block}'
        . '.chrison_row_item .chrison_image_a,.chrison_column_item .chrison_image_a{display:block}'
        . '</style>'
        . "\n!!!";
    return $style . "\n" . $html;
}

function bh_storys($openid, $body, $settings, array $bhDal)
{
    // 分类ID（插件设置）
    $mid = isset($settings['storys_mid']) ? (int)$settings['storys_mid'] : 0;
    if ($mid <= 0) {
        bh_reply(4005, '请先在 Typecho 插件设置中配置「说说分类ID」');
    }
    if (!$bhDal['selectOne']('metas', 'mid', array('mid' => $mid, 'type' => 'category'))) {
        bh_reply(4005, '说说分类ID不存在，请检查插件设置');
    }

    $author=max(1,(int)($settings['storys_author']??1));
    $user=$bhDal['selectOne']('users',array('uid','group'),array('uid'=>$author));
    if(!$user||!in_array($user['group'],array('administrator','editor'),true))bh_reply(4005,'说说发布作者无发布权限');
    // 基础字段
    $title = bh_param($body, 'title');
    if ($title === '') {
        $title = '未命名';
    }
    $title = bh_cut(strip_tags($title), 100);
    $content = htmlspecialchars(bh_cut(bh_param($body, 'content'), 2000), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');

    // 标签
    $tags = array();
    if (isset($body['tags']) && is_array($body['tags'])) {
        foreach ($body['tags'] as $t) {
            $t = bh_cut(trim((string)$t), 30);
            if ($t !== '') {
                $tags[] = $t;
            }
        }
    } elseif (bh_param($body, 'tags') !== '') {
        foreach (preg_split('/[\s、；;，,]+/u', bh_param($body, 'tags')) as $t) {
            $t = bh_cut(trim($t), 30);
            if ($t !== '') {
                $tags[] = $t;
            }
        }
    }
    $tags = array_slice(array_values(array_unique($tags)), 0, 10);

    // 图片下载本地化
    $images = isset($body['images']) && is_array($body['images']) ? array_slice($body['images'], 0, 9) : array();
    $imgs = bh_fetch_images($images);
    if($content===''&&!$imgs)bh_reply(4001,'正文和有效图片至少一项');

    $position = in_array(bh_param($body, 'imagePosition', 'bottom'), array('top', 'bottom'), true)
        ? bh_param($body, 'imagePosition', 'bottom') : 'bottom';
    $layout = in_array(bh_param($body, 'imageLayout', 'none'), array('none', 'grid9', 'grid4', 'row', 'column'), true)
        ? bh_param($body, 'imageLayout', 'none') : 'none';

    $loc = isset($body['location']) && is_array($body['location']) ? $body['location'] : array();
    $locName = bh_cut(trim((string)($loc['name'] ?? '')), 100);
    $locAddr = bh_cut(trim((string)($loc['address'] ?? '')), 200);
    $locLat = is_numeric($loc['latitude'] ?? null) ? (float)$loc['latitude'] : null;
    $locLng = is_numeric($loc['longitude'] ?? null) ? (float)$loc['longitude'] : null;
    if ($locLat !== null && ($locLat < -90 || $locLat > 90)) {
        $locLat = null;
    }
    if ($locLng !== null && ($locLng < -180 || $locLng > 180)) {
        $locLng = null;
    }

    // 唯一 slug
    $slug = bh_slug($title);
    if ($slug === '') {
        $slug = 'talk-' . substr(bin2hex(random_bytes(4)), 0, 8);
    }
    if ($bhDal['selectOne']('contents', 'cid', array('slug' => $slug, 'type' => 'post'))) {
        $slug .= '-' . bin2hex(random_bytes(6));
    }

    // 组装正文（markdown + 图片块）
    $block = bh_storys_html($layout, $imgs, isset($settings['lightbox']) ? $settings['lightbox'] : '1');
    $text = '<!--markdown-->';
    if ($position === 'top' && $block !== '') {
        $text .= $block . "\n\n";
    }
    $text .= $content;
    if ($position === 'bottom' && $block !== '') {
        $text .= "\n\n" . $block;
    }

    // 发布文章
    try {
        $bhDal['insert']('contents', array(
            'title' => $title,
            'slug' => $slug,
            'created' => time(),
            'modified' => time(),
            'text' => $text,
            'authorId' => $author,
            'type' => 'post',
            'status' => 'publish',
            'commentsNum' => 0,
            'allowComment' => 1,
            'allowPing' => 1,
            'allowFeed' => 1,
            'parent' => 0,
        ));
    } catch (\Throwable $e) {
        bh_reply(500, '文章创建失败：' . '请检查数据库');
    }
    $row = $bhDal['selectOne']('contents', 'cid', array('slug' => $slug, 'type' => 'post'), 'cid');
    $cid = $row ? (int)$row['cid'] : 0;
    if ($cid <= 0) {
        bh_reply(500, '文章创建失败：未获取到文章ID');
    }

    // 图片作为附件挂到文章
    foreach ($imgs as $im) {
        try {
            $bhDal['insert']('contents', array(
                'title' => $im['name'],
                'slug' => uniqid('bh'),
                'created' => time(),
                'modified' => time(),
                'text' => bh_typecho_json_config($bhDal) ? json_encode($im, JSON_UNESCAPED_UNICODE) : serialize($im),
                'authorId' => $author,
                'type' => 'attachment',
                'status' => 'publish',
                'parent' => $cid,
            ));
        } catch (\Throwable $e) {
            // 附件失败不影响文章
        }
    }

    // 分类归属（count 采用 读-改-写，兼容查询构造器）
    try {
        $bhDal['insert']('relationships', array('cid' => $cid, 'mid' => $mid));
        $catRow = $bhDal['selectOne']('metas', 'count', array('mid' => $mid, 'type' => 'category'));
        $bhDal['update']('metas', array('count' => (int)($catRow ? $catRow['count'] : 0) + 1), array('mid' => $mid, 'type' => 'category'));
    } catch (\Throwable $e) {
    }

    // 标签
    foreach ($tags as $tag) {
        try {
            $tagSlug = bh_slug($tag);
            if ($tagSlug === '') {
                $tagSlug = md5($tag);
            }
            $exist = $bhDal['selectOne']('metas', array('mid', 'count'), array('slug' => $tagSlug, 'type' => 'tag'));
            if ($exist) {
                $tagMid = (int)$exist['mid'];
                $bhDal['update']('metas', array('count' => (int)$exist['count'] + 1), array('mid' => $tagMid, 'type' => 'tag'));
            } else {
                $bhDal['insert']('metas', array(
                    'name' => $tag,
                    'slug' => $tagSlug,
                    'type' => 'tag',
                    'description' => '',
                    'count' => 1,
                    'order' => 0,
                    'parent' => 0,
                ));
                $newRow = $bhDal['selectOne']('metas', 'mid', array('slug' => $tagSlug, 'type' => 'tag'));
                $tagMid = $newRow ? (int)$newRow['mid'] : 0;
            }
            if ($tagMid > 0 && !$bhDal['selectOne']('relationships', 'cid', array('cid' => $cid, 'mid' => $tagMid))) {
                $bhDal['insert']('relationships', array('cid' => $cid, 'mid' => $tagMid));
            }
        } catch (\Throwable $e) {
            // 单个标签失败不影响发布
        }
    }

    // 自定义字段：来源与位置
    try {
        $fields = array('chrison_via' => '微信小程序');
        if ($locName !== '') {
            $fields['chrison_location_name'] = $locName;
        }
        if ($locAddr !== '') {
            $fields['chrison_location_address'] = $locAddr;
        }
        if ($locLat !== null) {
            $fields['chrison_location_latitude'] = (string)$locLat;
        }
        if ($locLng !== null) {
            $fields['chrison_location_longitude'] = (string)$locLng;
        }
        foreach ($fields as $name => $value) {
            $bhDal['insert']('fields', array(
                'cid' => $cid,
                'name' => $name,
                'type' => 'str',
                'str_value' => $value,
                'int_value' => 0,
                'float_value' => 0,
            ));
        }
    } catch (\Throwable $e) {
        // 字段失败不影响发布
    }

    bh_reply(0, '发布成功', array('cid' => $cid));
}
