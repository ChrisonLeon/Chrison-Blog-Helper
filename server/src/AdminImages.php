<?php
// Read-only administration of the existing public upload library.
// Monthly and filename formats match the legacy upload path; never traverse symlinks.
function cbh_admin_image_month($month) {
    return is_string($month) && preg_match('/^[0-9]{4}(?:0[1-9]|1[0-2])$/D', $month);
}
function cbh_admin_image_name($name) {
    return is_string($name) && preg_match('/^[a-f0-9]{16}\.(?:jpg|jpeg|png|webp|gif)$/D', $name);
}
function cbh_admin_image_directory($month) {
    if (!cbh_admin_image_month($month)) return null;
    $root = realpath(cbh_uploads_dir());
    if ($root === false) return null;
    $dir = $root . DIRECTORY_SEPARATOR . $month;
    if (is_link($dir) || !is_dir($dir) || realpath($dir) !== $dir) return null;
    return $dir;
}
function cbh_admin_image_file($relative) {
    if (!is_string($relative) || strlen($relative) > 40) return null;
    $parts = explode('/', $relative);
    if (count($parts) !== 2 || !cbh_admin_image_name($parts[1])) return null;
    $dir = cbh_admin_image_directory($parts[0]);
    if ($dir === null) return null;
    $file = $dir . DIRECTORY_SEPARATOR . $parts[1];
    if (is_link($file) || !is_file($file) || realpath($file) !== $file) return null;
    return $file;
}
function cbh_admin_image_rows($month) {
    $dir = cbh_admin_image_directory($month);
    if ($dir === null) return [];
    $rows = [];
    foreach (new DirectoryIterator($dir) as $entry) {
        $name = $entry->getFilename();
        if (!cbh_admin_image_name($name) || $entry->isLink() || !$entry->isFile()) continue;
        $rows[] = ['name'=>$name, 'bytes'=>$entry->getSize(), 'modified'=>$entry->getMTime()];
    }
    usort($rows, function ($a, $b) {
        return ($b['modified'] <=> $a['modified']) ?: strcmp($a['name'], $b['name']);
    });
    return $rows;
}

// Decode at most 10 MB / 12 megapixels. A large or corrupt historical image is
// still available through its existing public URL, but receives no thumbnail.
function cbh_admin_image_thumbnail($relative) {
    $file = cbh_admin_image_file($relative);
    if ($file === null || !function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) return null;
    $bytes = @filesize($file);
    if ($bytes === false || $bytes < 1 || $bytes > 10 * 1024 * 1024) return null;
    $info = @getimagesize($file);
    if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 12000000) return null;
    $types = ['jpg'=>IMAGETYPE_JPEG, 'jpeg'=>IMAGETYPE_JPEG, 'png'=>IMAGETYPE_PNG, 'gif'=>IMAGETYPE_GIF, 'webp'=>IMAGETYPE_WEBP];
    $extension = pathinfo($file, PATHINFO_EXTENSION);
    if (!isset($types[$extension]) || $info[2] !== $types[$extension]) return null;
    $data = @file_get_contents($file, false, null, 0, 10 * 1024 * 1024 + 1);
    if ($data === false || strlen($data) > 10 * 1024 * 1024) return null;
    $source = @imagecreatefromstring($data);
    unset($data);
    if (!$source) return null;
    $target = null;
    try {
        $w = imagesx($source); $h = imagesy($source);
        $ratio = min(1, 240 / max($w, $h));
        $tw = max(1, (int)round($w * $ratio)); $th = max(1, (int)round($h * $ratio));
        $target = imagecreatetruecolor($tw, $th);
        if (!$target) return null;
        imagefill($target, 0, 0, imagecolorallocate($target, 239, 244, 241));
        if (!imagecopyresampled($target, $source, 0, 0, 0, 0, $tw, $th, $w, $h)) return null;
        ob_start();
        try {
            $ok = imagejpeg($target, null, 78);
            $jpeg = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        return $ok && is_string($jpeg) && $jpeg !== '' ? $jpeg : null;
    } finally {
        if ($target) imagedestroy($target);
        imagedestroy($source);
    }
}
