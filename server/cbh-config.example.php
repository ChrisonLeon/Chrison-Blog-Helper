<?php
/**
 * Chrison Blog Helper - 中央服务器配置示例
 * 复制为 cbh-config.php 后按注释填写；执行 php bin/migrate.php
 */
return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'your_database',   // 数据库名
        'user' => 'your_username',   // 数据库用户
        'pass' => 'your_password',   // 数据库密码
        'prefix' => 'cbh_',          // 表前缀（特色前缀，避免与站点已有表冲突）
        'charset' => 'utf8mb4',
    ],
    'wx' => [
        // 小程序 AppID / AppSecret
        // AppSecret 在微信公众平台「开发管理 → 开发设置」中获取，务必保密，仅存于本服务器
        'appid' => 'YOUR_WECHAT_APPID',
        'appsecret' => '',
    ],
    'security' => [
        // 博客接口地址默认强制 https；确需允许 http 时改为 true（不建议）
        'allow_http' => false,
        'allowed_public_ports' => [], // 仅管理员配置额外公网端口
    ],
    // 接口文件日志：记录每次请求/返回/转发，位于 storage/logs/cbh-日期.log
    'log' => [
        'enabled' => true,     // 总开关（未配置本节时默认开启）
        'level' => 'info',    // 只记录事件及结果，不写请求体、凭证或第三方原文
        'days' => 14,          // 日志保留天数，自动清理
    ],
    'public_base_url' => 'https://helper.example.com',
    'admin' => ['secure_cookie' => true], // 生产 HTTPS 必须为 true
    'debug' => false, // 旧配置字段保留；详细状态只在管理后台展示
];
