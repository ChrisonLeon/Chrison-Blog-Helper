<?php
function cbh_config() {
    static $config = null;
    if ($config === null) {
        $file = dirname(__DIR__) . '/cbh-config.php';
        if (!is_file($file)) {
            // 兼容早期版本安装生成的 config.php
            $legacy = dirname(__DIR__) . '/config.php';
            $file = is_file($legacy) ? $legacy : '';
        }
        if ($file === '') {
            if(PHP_SAPI==='cli')throw new RuntimeException('Missing cbh-config.php');
            cbh_fail(5000, '系统未安装：缺少 cbh-config.php，请使用 CLI 完成安装');
        }
        $config = require $file;
    }
    return $config;
}

function cbh_cfg($key, $default = null) {
    // 支持 'db.host' 形式的点号取值
    $arr = cbh_config();
    foreach (explode('.', $key) as $k) {
        if (!is_array($arr) || !array_key_exists($k, $arr)) {
            return $default;
        }
        $arr = $arr[$k];
    }
    return $arr;
}

function cbh_table($name) {
    $prefix=cbh_cfg('db.prefix','cbh_');
    if(!is_string($prefix)||!preg_match('/^[A-Za-z0-9_]{1,32}$/D',$prefix)||!preg_match('/^[a-z_]+$/D',$name)) throw new RuntimeException('Invalid table identifier');
    return $prefix.$name;
}

// ---------------------------------------------------------------------------
// 文件日志（config 中 'log' => ['enabled'=>bool, 'level'=>'debug'|'info', 'days'=>N]）
// 未配置 log 键时视为开启 debug 级别，便于部署排查；日志位于 storage/logs/
// ---------------------------------------------------------------------------
