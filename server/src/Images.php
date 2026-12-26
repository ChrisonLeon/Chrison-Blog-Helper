<?php
function cbh_uploads_dir() {
    $dir = dirname(__DIR__) . '/uploads';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

// 上传文件的公开访问根地址（按当前请求自动推导）
function cbh_uploads_base() {
    static $base = null;
    if ($base === null) {
        $configured=cbh_cfg('public_base_url','');
        if($configured!=='') return rtrim($configured,'/').'/uploads';
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
        $scheme = ($https || !cbh_cfg('security.allow_http', false)) ? 'https' : 'http';
        $host = $_SERVER['SERVER_NAME'] ?? 'localhost';
        if(!preg_match('/^[a-zA-Z0-9.-]+(?::[0-9]+)?$/D',$host)) throw new RuntimeException('Invalid host');
        $dirBase = rtrim(str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/')), '/');
        $base = $scheme . '://' . $host . $dirBase . '/uploads';
    }
    return $base;
}

// 压缩图片（朋友圈水平：长边 ≤1440px、JPEG 质量 78；PNG 保透明；GIF 动图原样保留）
// 成功返回 array(压缩后的临时文件路径, 新扩展名)，无需/失败返回 null（保持原图）
function cbh_compress_image($srcPath, $ext) {
    if (!function_exists('imagecreatefromstring') || $ext === 'gif') {
        return null;
    }
    $data = @file_get_contents($srcPath);
    if ($data === false) {
        return null;
    }
    $img = @imagecreatefromstring($data);
    if (!$img) {
        return null;
    }
    $w = imagesx($img);
    $h = imagesy($img);

    // EXIF 方向矫正（手机 JPEG 常见）
    if ($ext === 'jpg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($srcPath);
        $orientation = isset($exif['Orientation']) ? (int)$exif['Orientation'] : 1;
        $angleMap = array(3 => 180, 6 => -90, 8 => 90);
        if (isset($angleMap[$orientation])) {
            $rotated = imagerotate($img, $angleMap[$orientation], 0);
            if ($rotated) {
                imagedestroy($img);
                $img = $rotated;
                if ($orientation === 6 || $orientation === 8) {
                    list($w, $h) = array($h, $w);
                }
            }
        }
    }

    $maxEdge = 1440;
    $scale = max($w, $h) > $maxEdge ? $maxEdge / max($w, $h) : 1.0;
    // 尺寸已达标且体积不大：不折腾
    if ($scale === 1.0 && filesize($srcPath) <= 400 * 1024) {
        imagedestroy($img);
        return null;
    }

    $nw = (int)round($w * $scale);
    $nh = (int)round($h * $scale);
    if ($nw < 1 || $nh < 1) {
        imagedestroy($img);
        return null;
    }

    $out = imagecreatetruecolor($nw, $nh);
    if ($ext === 'png') {
        imagealphablending($out, false);
        imagesavealpha($out, true);
        $transparent = imagecolorallocatealpha($out, 0, 0, 0, 127);
        imagefill($out, 0, 0, $transparent);
    }
    imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($img);

    $tmp = tempnam(sys_get_temp_dir(), 'bh');
    $ok = false;
    $newExt = $ext;
    if ($ext === 'png') {
        $ok = imagepng($out, $tmp, 6);
    } else {
        // jpeg/webp 统一输出为高质量 JPEG
        $newExt = 'jpg';
        $ok = imagejpeg($out, $tmp, 78);
    }
    imagedestroy($out);
    if (!$ok) {
        @unlink($tmp);
        return null;
    }
    // 压缩后反而更大则放弃
    if (filesize($tmp) >= filesize($srcPath)) {
        @unlink($tmp);
        return null;
    }
    return array($tmp, $newExt);
}

// 保存一张上传图片；成功返回相对路径（Ym/name.ext），失败返回 null
function cbh_store_upload($file) {
    if (!isset($file) || !is_array($file) || $file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    if ($file['size'] <= 0 || $file['size'] > 10 * 1024 * 1024) {
        return null;
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return null;
    }
    // 扩展名白名单（后缀 + 内容探测双校验）
    $allowed = array('jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif');
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset($allowed[$ext])) {
        $ext = '';
    }
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        $byMime = array_search($mime, $allowed, true);
        if ($byMime === false) {
            return null;
        }
        if ($ext === '' || $allowed[$ext] !== $mime) {
            $ext = $byMime;
        }
    }
    $info=@getimagesize($file['tmp_name']);
    if (!$info || $info[0]<1 || $info[1]<1 || $info[0]*$info[1]>24000000 || $ext === '' || !function_exists('finfo_open')) return null;
    $sub = date('Ym');
    $dir = cbh_uploads_dir() . '/' . $sub;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return null;
    }
    $name = bin2hex(random_bytes(8));

    // 先压缩（朋友圈水平），压缩失败则原样保存
    $compressed = cbh_compress_image($file['tmp_name'], $ext);
    if ($compressed !== null) {
        list($tmpPath, $ext) = $compressed;
        $finalPath = $dir . '/' . $name . '.' . $ext;
        if (@rename($tmpPath, $finalPath) || @copy($tmpPath, $finalPath)) {
            @unlink($tmpPath);
            return $sub . '/' . $name . '.' . $ext;
        }
        @unlink($tmpPath);
    }
    if (!@move_uploaded_file($file['tmp_name'], $dir . '/' . $name . '.' . $ext)) {
        return null;
    }
    return $sub . '/' . $name . '.' . $ext;
}

