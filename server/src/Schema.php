<?php
const CBH_TABLES_SQL = [
    // 日志表：记录每次推送/转发的请求与博客端响应
    '{p}log' => "CREATE TABLE IF NOT EXISTS {p}log (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        openid VARCHAR(64) NOT NULL DEFAULT '',
        action VARCHAR(32) NOT NULL DEFAULT '',
        request_data TEXT NULL,
        forward_url VARCHAR(255) NOT NULL DEFAULT '',
        response_data TEXT NULL,
        result TINYINT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY idx_action_created (action, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // 运动明细表：每次「发射」的步数记录及转发结果
    '{p}steps' => "CREATE TABLE IF NOT EXISTS {p}steps (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        openid VARCHAR(64) NOT NULL,
        steps INT UNSIGNED NOT NULL DEFAULT 0,
        step_date DATE NOT NULL,
        forward_status TINYINT NOT NULL DEFAULT 0,
        forward_msg VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY idx_openid_created (openid, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // 心情状态明细表：每次「发射」的心情/emoji/文字记录及转发结果
    '{p}status' => "CREATE TABLE IF NOT EXISTS {p}status (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        openid VARCHAR(64) NOT NULL,
        emoji_id VARCHAR(32) NOT NULL DEFAULT '',
        emoji_name VARCHAR(32) NOT NULL DEFAULT '',
        emoji VARCHAR(32) NOT NULL DEFAULT '',
        custom_text VARCHAR(100) NOT NULL DEFAULT '',
        forward_status TINYINT NOT NULL DEFAULT 0,
        forward_msg VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY idx_openid_created (openid, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // 用户配置表：一个 openid 一条，保存用户博客的对接配置（需求3）
    '{p}user_config' => "CREATE TABLE IF NOT EXISTS {p}user_config (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        openid VARCHAR(64) NOT NULL,
        blog_type VARCHAR(20) NOT NULL DEFAULT 'typecho',
        site_url VARCHAR(255) NOT NULL DEFAULT '',
        api_url VARCHAR(255) NOT NULL DEFAULT '',
        secret VARCHAR(128) NOT NULL DEFAULT '',
        last_push_at DATETIME NULL DEFAULT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uk_openid (openid)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // 会话表：token + session_key（服务端保管，用于解密微信运动数据）
    '{p}session' => "CREATE TABLE IF NOT EXISTS {p}session (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        token VARCHAR(64) NOT NULL,
        openid VARCHAR(64) NOT NULL,
        session_key VARCHAR(64) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        expires_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uk_token (token),
        UNIQUE KEY uk_openid (openid)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // 说说表：文字 + 图片（URL 列表）+ 位置 + 转发结果
    '{p}talk' => "CREATE TABLE IF NOT EXISTS {p}talk (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        openid VARCHAR(64) NOT NULL,
        title VARCHAR(100) NOT NULL DEFAULT '',
        content TEXT NULL,
        tags VARCHAR(255) NOT NULL DEFAULT '',
        images TEXT NULL,
        image_position VARCHAR(10) NOT NULL DEFAULT 'bottom',
        image_layout VARCHAR(10) NOT NULL DEFAULT 'none',
        location_name VARCHAR(100) NOT NULL DEFAULT '',
        location_address VARCHAR(200) NOT NULL DEFAULT '',
        location_latitude DECIMAL(10,6) NULL DEFAULT NULL,
        location_longitude DECIMAL(10,6) NULL DEFAULT NULL,
        forward_status TINYINT NOT NULL DEFAULT 0,
        forward_msg VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY idx_openid_created (openid, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];

const CBH_2027_TABLES = [
    "CREATE TABLE IF NOT EXISTS {p}user_control (
        openid VARCHAR(64) PRIMARY KEY, suspended TINYINT NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS {p}upload_owner (
        path VARCHAR(100) PRIMARY KEY, openid VARCHAR(64) NOT NULL,
        bytes BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
        KEY idx_openid_created(openid,created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS {p}request_receipt (
        request_key CHAR(64) PRIMARY KEY, fingerprint CHAR(64) NOT NULL, response MEDIUMTEXT NULL,
        created_at DATETIME NOT NULL, KEY idx_created(created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS {p}rate_limit (
        scope CHAR(64) NOT NULL, bucket BIGINT NOT NULL, hits INT UNSIGNED NOT NULL,
        PRIMARY KEY(scope,bucket), KEY idx_bucket(bucket)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS {p}admin (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(80) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS {p}blog_protocol (
        openid VARCHAR(64) NOT NULL PRIMARY KEY, credential_hash CHAR(64) NOT NULL,
        enabled_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS {p}blog_capability (
        openid VARCHAR(64) NOT NULL, credential_hash CHAR(64) NOT NULL,
        protocol TINYINT NOT NULL, checked_at DATETIME NOT NULL,
        PRIMARY KEY(openid,credential_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS {p}push_task (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id CHAR(32) NOT NULL UNIQUE,
        openid VARCHAR(64) NOT NULL, action VARCHAR(16) NOT NULL, business_id BIGINT UNSIGNED NOT NULL,
        credential_hash CHAR(64) NOT NULL, protocol TINYINT NOT NULL DEFAULT 1,
        keyfield VARCHAR(255) NOT NULL, payload MEDIUMTEXT NOT NULL,
        state VARCHAR(16) NOT NULL, attempts INT UNSIGNED NOT NULL DEFAULT 0,
        last_error VARCHAR(255) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
        KEY idx_state_updated(state,updated_at), KEY idx_openid_created(openid,created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS {p}admin_audit (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, admin_id INT UNSIGNED NOT NULL,
        action VARCHAR(50) NOT NULL, target VARCHAR(100) NOT NULL,
        created_at DATETIME NOT NULL, KEY idx_created(created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS {p}schema_version (
        version VARCHAR(30) PRIMARY KEY, applied_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
function cbh_migrate() {
    $prefix=cbh_cfg('db.prefix','cbh_');
    cbh_table('log'); // validate prefix before SQL
    $db=cbh_db();
    $lock=cbh_fetch('SELECT GET_LOCK(?,20) AS acquired',['cbh_migrate_'.substr(hash('sha256',cbh_cfg('db.name').$prefix),0,40)]);
    if((int)$lock['acquired']!==1)throw new RuntimeException('Migration locked');
    try {
        foreach(array_merge(array_values(CBH_TABLES_SQL),CBH_2027_TABLES) as $sql)$db->exec(str_replace('{p}',$prefix,$sql));
        cbh_migrate_legacy_columns();
        cbh_query('INSERT IGNORE INTO '.cbh_table('schema_version').' (version,applied_at) VALUES (?,NOW())',['2027.0.0']);
        cbh_query('INSERT INTO '.cbh_table('blog_capability').' (openid,credential_hash,protocol,checked_at) SELECT openid,credential_hash,2,enabled_at FROM '.cbh_table('blog_protocol').' ON DUPLICATE KEY UPDATE protocol=2');
        cbh_query('INSERT INTO '.cbh_table('blog_capability').' (openid,credential_hash,protocol,checked_at) SELECT openid,credential_hash,2,MAX(updated_at) FROM '.cbh_table('push_task')." WHERE protocol=2 AND state='success' GROUP BY openid,credential_hash ON DUPLICATE KEY UPDATE protocol=2");
        cbh_query('INSERT IGNORE INTO '.cbh_table('schema_version').' (version,applied_at) VALUES (?,NOW())',['2027.0.1']);
    } finally {
        cbh_query('SELECT RELEASE_LOCK(?)',['cbh_migrate_'.substr(hash('sha256',cbh_cfg('db.name').$prefix),0,40)]);
    }
}

// Add only known optional columns that earlier versions may not have; never rename/drop columns.
function cbh_migrate_legacy_columns(){
    $optional=[
        'user_config'=>['last_push_at'=>'DATETIME NULL DEFAULT NULL'],
        'talk'=>[
            'tags'=>"VARCHAR(255) NOT NULL DEFAULT ''",'images'=>'TEXT NULL',
            'image_position'=>"VARCHAR(10) NOT NULL DEFAULT 'bottom'",'image_layout'=>"VARCHAR(10) NOT NULL DEFAULT 'none'",
            'location_name'=>"VARCHAR(100) NOT NULL DEFAULT ''",'location_address'=>"VARCHAR(200) NOT NULL DEFAULT ''",
            'location_latitude'=>'DECIMAL(10,6) NULL DEFAULT NULL','location_longitude'=>'DECIMAL(10,6) NULL DEFAULT NULL',
        ],
        'steps'=>['forward_status'=>'TINYINT NOT NULL DEFAULT 0','forward_msg'=>"VARCHAR(255) NOT NULL DEFAULT ''"],
        'status'=>['forward_status'=>'TINYINT NOT NULL DEFAULT 0','forward_msg'=>"VARCHAR(255) NOT NULL DEFAULT ''"],
    ];
    $required=[
        'session'=>['id','token','openid','session_key','expires_at','created_at'],
        'user_config'=>['id','openid','blog_type','site_url','api_url','secret','created_at','updated_at'],
        'steps'=>['id','openid','steps','step_date','created_at'],
        'status'=>['id','openid','emoji_id','emoji_name','emoji','custom_text','created_at'],
        'talk'=>['id','openid','title','content','forward_status','forward_msg','created_at'],
        'log'=>['id','openid','action','request_data','forward_url','response_data','result','created_at'],
    ];
    foreach($required as $table=>$fields){
        $name=cbh_table($table);
        $rows=cbh_query('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$name])->fetchAll();
        $actual=array_column($rows,'COLUMN_NAME');
        foreach($fields as $field)if(!in_array($field,$actual,true))throw new RuntimeException('Unexpected legacy schema: '.$table.'.'.$field);
        foreach($optional[$table]??[] as $field=>$definition)if(!in_array($field,$actual,true))cbh_db()->exec('ALTER TABLE '.$name.' ADD COLUMN '.$field.' '.$definition);
    }
}
