<?php
function bh_expected_columns($tableNoPrefix)
{
    // 字段 => [MySQL 定义, SQLite 定义]
    switch ($tableNoPrefix) {
        case 'blog_helper_wechat':
            return array(
                'openid'    => array("VARCHAR(64) NOT NULL DEFAULT ''", "VARCHAR(64) NOT NULL DEFAULT ''"),
                'steps'     => array('INT UNSIGNED NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'),
                'step_date' => array("DATE NOT NULL DEFAULT '1970-01-01'", "DATE NOT NULL DEFAULT '1970-01-01'"),
                'created'   => array("DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00'", "DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00'"),
            );
        case 'blog_helper_status':
            return array(
                'openid'      => array("VARCHAR(64) NOT NULL DEFAULT ''", "VARCHAR(64) NOT NULL DEFAULT ''"),
                'emoji_id'    => array("VARCHAR(32) NOT NULL DEFAULT ''", "VARCHAR(32) NOT NULL DEFAULT ''"),
                'emoji_name'  => array("VARCHAR(32) NOT NULL DEFAULT ''", "VARCHAR(32) NOT NULL DEFAULT ''"),
                'emoji'       => array("VARCHAR(32) NOT NULL DEFAULT ''", "VARCHAR(32) NOT NULL DEFAULT ''"),
                'custom_text' => array("VARCHAR(100) NOT NULL DEFAULT ''", "VARCHAR(100) NOT NULL DEFAULT ''"),
                'created'     => array("DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00'", "DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00'"),
            );
        case 'blog_helper_log':
            return array(
                'openid'       => array("VARCHAR(64) NOT NULL DEFAULT ''", "VARCHAR(64) NOT NULL DEFAULT ''"),
                'action'       => array("VARCHAR(32) NOT NULL DEFAULT ''", "VARCHAR(32) NOT NULL DEFAULT ''"),
                'request_data' => array('TEXT NULL', 'TEXT'),
                'result'       => array('TINYINT NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'),
                'created'      => array("DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00'", "DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00'"),
            );
    }
    return array();
}

// 从入库异常信息里解析缺列的字段名
// MySQL: Column not found: 1054 Unknown column 'step_date' in 'field list'
// SQLite: table xxx has no column named step_date
function bh_missing_column($errText)
{
    $errText = (string)$errText;
    if (preg_match("/Unknown column '([^']+)'/i", $errText, $m)) {
        return $m[1];
    }
    if (preg_match('/has no column named\s+(\S+)/i', $errText, $m)) {
        return rtrim($m[1], "',\"");
    }
    return '';
}

// 解析出缺列则补列，返回是否补列成功。$bhDb（Typecho 1.2/1.3+，MySQL/SQLite 均可）
// 与 $bhPdo（旧版常量式连接，仅 MySQL）二选一
function bh_repair_missing_column($tableNoPrefix, $errText)
{
    global $bhDb, $bhPdo, $bhPrefix;
    $column = bh_missing_column($errText);
    $defs = bh_expected_columns($tableNoPrefix);
    if ($column === '' || !isset($defs[$column])) {
        return false;
    }
    $isMysql = true;
    if (isset($bhDb)) {
        try {
            $isMysql = stripos((string)$bhDb->getAdapterName(), 'mysql') !== false;
        } catch (\Throwable $e) {
        }
    }
    $def = $isMysql ? $defs[$column][0] : $defs[$column][1];
    $qt = $isMysql ? '`' : '"';
    $sql = 'ALTER TABLE ' . $qt . $bhPrefix . $tableNoPrefix . $qt
        . ' ADD COLUMN ' . $qt . $column . $qt . ' ' . $def;
    try {
        if (isset($bhDb)) {
            $bhDb->query($sql);
        } else {
            $bhPdo->exec($sql);
        }
        return true;
    } catch (\Throwable $e) {
        return false;
    }
}


function bh_typecho_json_config($dal){
    $r=$dal['selectOne']('options','value',array('name'=>'version'));
    $v=$r['value']??'';
    return preg_match('/(\d+\.\d+\.\d+)/',$v,$m)&&version_compare($m[1],'1.3.0','>=');
}
