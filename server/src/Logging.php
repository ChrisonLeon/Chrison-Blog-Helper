<?php
function cbh_write_log($level, $tag, $data) {
    try {
        // 独立读取日志配置，不经过 cbh_config()——
        // 否则“配置缺失报错 → 响应 → 写日志 → 读配置”会形成递归
        static $logCfg = null;
        if ($logCfg === null) {
            $logCfg = [];
            foreach (['cbh-config.php', 'config.php'] as $__name) {
                $__file = dirname(__DIR__) . '/' . $__name;
                if (is_file($__file)) {
                    $__all = require $__file;
                    if (is_array($__all) && isset($__all['log']) && is_array($__all['log'])) {
                        $logCfg = $__all['log'];
                    }
                    break;
                }
            }
        }
        $enabled = array_key_exists('enabled', $logCfg) ? $logCfg['enabled'] : true;
        if (!$enabled) {
            return;
        }
        $minLevel = (isset($logCfg['level']) && $logCfg['level'] === 'info') ? 'info' : 'debug';
        if ($minLevel === 'info' && $level === 'debug') {
            return;
        }
        $dir = dirname(__DIR__) . '/storage/logs';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return;
        }
        $text = (is_array($data) || is_object($data))
            ? json_encode($data, JSON_UNESCAPED_UNICODE)
            : (string)$data;
        @file_put_contents(
            $dir . '/cbh-' . date('Y-m-d') . '.log',
            '[' . date('Y-m-d H:i:s') . '][' . $level . '][' . $tag . '] ' . $text . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
        // 低频触发过期日志清理
        if (random_int(0, 200) === 0) {
            cbh_log_gc(isset($logCfg['days']) ? (int)$logCfg['days'] : 14, $dir);
        }
    } catch (Exception $e) {
        // 日志失败不影响主流程
    }
}

function cbh_log_gc($days, $dir) {
    $files = glob($dir . '/cbh-*.log') ?: [];
    foreach ($files as $file) {
        if (filemtime($file) < strtotime('-' . max(1, $days) . ' days')) {
            @unlink($file);
        }
    }
}

// 遮蔽敏感字段（token/secret/session_key 只留前 6 位），超长值截断
function cbh_mask($data) {
    if (!is_array($data)) {
        return $data;
    }
    foreach ($data as $k => $v) {
        if (is_array($v)) {
            $data[$k] = cbh_mask($v);
        } elseif (is_string($v) && preg_match('/token|secret|session_key|openid|sign|encryptedData|^iv$|^code$|password|raw/i', (string)$k)) {
            $data[$k] = '[REDACTED]';
        } elseif (is_string($v) && strlen($v) > 160) {
            $data[$k] = mb_substr($v, 0, 160) . '…(' . strlen($v) . 'chars)';
        }
    }
    return $data;
}

function cbh_client_ip() {
    return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '-';
}

// ---------------------------------------------------------------------------
// 说说图片上传（存储到 server/uploads/，公开可访问；博客端发射时下载本地化）
// ---------------------------------------------------------------------------
