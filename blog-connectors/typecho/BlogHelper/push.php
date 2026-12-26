<?php
/**
 * Blog Helper - Typecho 独立推送接口入口
 *
 * 接口地址：https://站点域名/usr/plugins/BlogHelper/push.php
 *
 * 兼容两种站点配置格式（加载 config.inc.php 后自动识别）：
 *   - Typecho 1.2/1.3+：config 内部完成 \Typecho\Db 初始化，直接复用站点数据库实例
 *   - 旧版 Typecho（define 常量式）：使用常量自建 PDO 连接
 *
 * 协议：POST JSON {action, openid, timestamp, nonce, ...业务字段, sign}
 *   sign = sha256(action + openid + timestamp + nonce + keyfield + secret) 小写hex
 *   keyfield：steps→步数字符串；status→emojiId；ping→空串；timestamp 偏差 ≤300 秒
 * 响应：{"code":0,"msg":"ok","data":{...}}
 */

error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__.'/includes/SafeHttp.php';
require_once __DIR__.'/includes/Protocol.php';
require_once __DIR__.'/includes/Receipt.php';
require_once __DIR__.'/includes/Storage.php';
require_once __DIR__.'/includes/Story.php';

function bh_reply($code, $msg, $data = null)
{
    $resp = array('code' => $code, 'msg' => $msg);
    if ($data !== null) {
        $resp['data'] = $data;
    }
    $resp=bh_receipt_complete($resp);
    echo json_encode($resp, JSON_UNESCAPED_UNICODE);
    exit;
}

function bh_param($body, $key, $default = '')
{
    return isset($body[$key]) && is_scalar($body[$key]) ? trim((string)$body[$key]) : $default;
}

function bh_decode_settings($value)
{
    $decoded = json_decode((string)$value, true);
    if (is_array($decoded)) {
        return $decoded;
    }
    $legacy = @unserialize((string)$value,array('allowed_classes'=>false));
    return is_array($legacy) ? $legacy : array();
}

function bh_cut($text, $max)
{
    $text = (string)$text;
    return function_exists('mb_substr') ? mb_substr($text, 0, $max) : substr($text, 0, $max);
}

// ---------------------------------------------------------------------------
// 数据表结构自修复：插件只覆盖文件升级（未停用/启用）时旧表不会自动补列，
// 入库报缺列错误时按错误信息补列并重试一次。NOT NULL 一律带默认值：
// SQLite 硬性要求，同时兼容 MySQL 严格模式。
// ---------------------------------------------------------------------------
// ---------------------------------------------------------------------------
// 1. 加载站点配置（本文件位于 /usr/plugins/BlogHelper/）
// ---------------------------------------------------------------------------
$bhRoot = dirname(__DIR__, 3);
$configFile = $bhRoot . '/config.inc.php';
if (!is_file($configFile)) {
    bh_reply(5000, '未找到站点配置文件 config.inc.php');
}
require $configFile;

// ---------------------------------------------------------------------------
// 2. 统一数据库访问层
// $bhInsert：插入一行；$bhDal：storys 使用的查询单行/插入/更新（均为查询构造器或预处理，无裸 SQL 拼参）
// ---------------------------------------------------------------------------
$bhInsert = null;   // function (string $tableNoPrefix, array $row)
$bhDal = null;      // array of closures
$bhPrefix = null;

if (class_exists('\Typecho\Db')) {
    // Typecho 1.2/1.3+：config.inc.php 已完成 Db 初始化。
    // 注意：Db::query() 第二参数是 int $op，不支持传参数数组，
    // 因此查询一律使用查询构造器（insert/select/update），与官方用法一致。
    try {
        $bhDb = \Typecho\Db::get();
        $bhPrefix = $bhDb->getPrefix();
    } catch (\Throwable $e) {
        bh_reply(5000, '站点数据库初始化失败：' . '请检查插件配置及数据库');
    }

    $bhInsert = function ($tableNoPrefix, array $row) use ($bhDb) {
        $bhDb->query($bhDb->insert('table.' . $tableNoPrefix)->rows($row));
    };
    $bhDal = array(
        // 单行查询：selectOne('metas', 'mid', ['mid' => 1, 'type' => 'category'], 'cid')
        'selectOne' => function ($tableNoPrefix, $cols, array $where, $orderBy = '') use ($bhDb) {
            $cols = is_array($cols) ? $cols : array($cols);
            $select = call_user_func_array(array($bhDb,'select'),$cols)->from('table.' . $tableNoPrefix);
            foreach ($where as $col => $value) {
                $select->where($col . ' = ?', $value);
            }
            if ($orderBy !== '') {
                $select->order($orderBy, \Typecho\Db::SORT_DESC);
            }
            $row = $bhDb->fetchRow($select);
            return $row ? $row : null;
        },
        'insert' => function ($tableNoPrefix, array $row) use ($bhDb) {
            $bhDb->query($bhDb->insert('table.' . $tableNoPrefix)->rows($row));
        },
        'update' => function ($tableNoPrefix, array $row, array $where) use ($bhDb) {
            $update = $bhDb->update('table.' . $tableNoPrefix)->rows($row);
            foreach ($where as $col => $value) {
                $update->where($col . ' = ?', $value);
            }
            $bhDb->query($update);
        },
    );
} elseif (defined('__TYPECHO_DB_HOST__') && defined('__TYPECHO_DB_DATABASE__')
    && (!defined('__TYPECHO_ADAPTER_NAME__') || stripos(__TYPECHO_ADAPTER_NAME__, 'sqlite') === false)) {
    // 旧版 Typecho（define 常量式）：自建 PDO（仅 MySQL）
    $bhHost = __TYPECHO_DB_HOST__;
    if (strpos($bhHost, ':') !== false) {
        list($bhHost, $bhPort) = explode(':', $bhHost, 2);
    } else {
        $bhPort = defined('__TYPECHO_DB_PORT__') ? __TYPECHO_DB_PORT__ : '3306';
    }
    $bhCharset = defined('__TYPECHO_DB_CHAR__') ? __TYPECHO_DB_CHAR__ : 'utf8mb4';
    try {
        $bhPdo = new PDO(
            'mysql:host=' . $bhHost . ';port=' . $bhPort . ';dbname=' . __TYPECHO_DB_DATABASE__ . ';charset=' . $bhCharset,
            __TYPECHO_DB_USER__,
            __TYPECHO_DB_PASSWORD__,
            array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 5,
            )
        );
    } catch (PDOException $e) {
        bh_reply(5000, '数据库连接失败：' . '请检查插件配置及数据库');
    }
    $bhPrefix = defined('__TYPECHO_DB_PREFIX__') ? __TYPECHO_DB_PREFIX__ : 'typecho_';

    $bhInsert = function ($tableNoPrefix, array $row) use ($bhPdo, $bhPrefix) {
        $cols = array_keys($row);
        $marks = implode(',', array_fill(0, count($cols), '?'));
        $stmt = $bhPdo->prepare("INSERT INTO `{$bhPrefix}{$tableNoPrefix}` (`" . implode('`,`', $cols) . "`) VALUES ({$marks})");
        $stmt->execute(array_values($row));
    };
    $bhDal = array(
        'selectOne' => function ($tableNoPrefix, $cols, array $where, $orderBy = '') use ($bhPdo, $bhPrefix) {
            if (!is_array($cols)) {
                $cols = array($cols);
            }
            $sql = 'SELECT ' . implode(',', array_map(function ($c) {
                return '`' . $c . '`';
            }, $cols)) . ' FROM `' . $bhPrefix . $tableNoPrefix . '`';
            $params = array();
            foreach ($where as $col => $value) {
                $sql .= (count($params) === 0 ? ' WHERE' : ' AND') . ' `' . $col . '` = ?';
                $params[] = $value;
            }
            if ($orderBy !== '') {
                $sql .= ' ORDER BY `' . $orderBy . '` DESC';
            }
            $stmt = $bhPdo->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch();
            return $row ? $row : null;
        },
        'insert' => function ($tableNoPrefix, array $row) use ($bhPdo, $bhPrefix) {
            $cols = array_keys($row);
            $marks = implode(',', array_fill(0, count($cols), '?'));
            $stmt = $bhPdo->prepare("INSERT INTO `{$bhPrefix}{$tableNoPrefix}` (`" . implode('`,`', $cols) . "`) VALUES ({$marks})");
            $stmt->execute(array_values($row));
        },
        'update' => function ($tableNoPrefix, array $row, array $where) use ($bhPdo, $bhPrefix) {
            $sets = array();
            $params = array();
            foreach ($row as $col => $value) {
                $sets[] = '`' . $col . '` = ?';
                $params[] = $value;
            }
            foreach ($where as $col => $value) {
                $sql_where[] = '`' . $col . '` = ?';
                $params[] = $value;
            }
            $stmt = $bhPdo->prepare('UPDATE `' . $bhPrefix . $tableNoPrefix . '` SET ' . implode(',', $sets) . ' WHERE ' . implode(' AND ', $sql_where));
            $stmt->execute($params);
        },
    );
} else {
    bh_reply(5000, '无法识别站点配置文件格式');
}

// 表前缀占位：{p} 在 SQL 中统一替换
function bh_table_sql($sql, $prefix)
{
    return str_replace('{p}', $prefix, $sql);
}

// ---------------------------------------------------------------------------
// 3. 读取授权密令（Typecho 插件配置保存在 options 表，序列化存储）
// ---------------------------------------------------------------------------
$secret = '';
try {
    if (isset($bhDb)) {
        $row = $bhDb->fetchRow($bhDb->select()->from('table.options')->where('name = ?', 'plugin:BlogHelper')->where('user = ?', 0));
    } else {
        $row = $bhDal['selectOne']('options','value',array('name'=>'plugin:BlogHelper','user'=>0));
    }
    $settings = $row ? bh_decode_settings($row['value']) : array();
    $activeRow=$bhDal['selectOne']('options','value',array('name'=>'plugins','user'=>0));
    if($activeRow){
        $active=bh_decode_settings($activeRow['value']);
        if(isset($active['activated'])&&is_array($active['activated'])&&!array_key_exists('BlogHelper',$active['activated']))bh_reply(403,'Blog Helper 插件未启用');
    }
    if (is_array($settings) && isset($settings['secret_key'])) {
        $secret = (string)$settings['secret_key'];
    }
} catch (\Throwable $e) {
    bh_reply(5000, '读取插件配置失败：' . '请检查插件配置及数据库');
}
if (strlen($secret) < 16) {
    bh_reply(5000, '插件未正确配置授权密令，请到 Typecho 后台 Blog Helper 插件设置查看');
}

// ---------------------------------------------------------------------------
// 4. 解析请求（浏览器/GET 直接访问返回运行状态，便于确认部署）
// ---------------------------------------------------------------------------
if((int)($_SERVER['CONTENT_LENGTH']??0)>262144)bh_reply(4001,'请求体过大');
$body = json_decode((string)file_get_contents('php://input',false,null,0,262145), true);
if (($_SERVER['REQUEST_METHOD']??'GET')==='GET') {
    bh_reply(0, 'Blog Helper Typecho 插件运行正常', array(
        'plugin' => 'BlogHelper-Typecho',
        'version' => '2027.0.2',
        'protocols' => array(2),
        'usage' => 'POST JSON {action:ping|steps|status|storys,...}（由中央服务器转发调用）',
    ));
}

if(!is_array($body)||($_SERVER['REQUEST_METHOD']??'POST')!=='POST')bh_reply(4001,'请求体不是合法JSON');
$action = bh_param($body, 'action');
$openid = bh_param($body, 'openid');
$timestamp = bh_param($body, 'timestamp');
$nonce = bh_param($body, 'nonce');
$sign = bh_param($body, 'sign');

if ($action === '' || $openid === '' || $sign === '') {
    bh_reply(4001, '参数异常（action/openid/sign 缺失）');
}
if (!preg_match('/^[A-Za-z0-9_-]{6,64}$/', $openid)) {
    bh_reply(4001, 'openid 格式异常');
}
if (!ctype_digit((string)$timestamp) || abs(time() - (int)$timestamp) > 300) {
    bh_reply(4002, '请求已过期，请校准服务器时间');
}
if (strlen($nonce) < 8 || strlen($nonce)>128 || !preg_match('/^[A-Za-z0-9_-]+$/D',$nonce)) {
    bh_reply(4001, 'nonce 参数异常');
}

// Keep the original URL and action names; all POSTs, including ping, require V2.
if(($body['protocol']??null)!==2)bh_reply(403,'本站仅接受 V2 协议',array('protocols'=>array(2)));
if(!CbhProtocol::validV2($body,$secret))bh_reply(403,'V2 签名校验失败',array('protocols'=>array(2)));
if(!in_array($action,array('ping','steps','status','storys'),true))bh_reply(4004,'action 暂未开放');
if($action==='steps' && (!isset($body['steps']) || !is_numeric($body['steps']) || (int)$body['steps']<0))bh_reply(4001,'步数参数异常');

bh_receipt_begin($body,$secret);
// ---------------------------------------------------------------------------
// 5. 业务入库（统一走 $bhInsert，写入当前模式的数据库）
// ---------------------------------------------------------------------------
$bhLog = function ($logAction, $logData, $logResult) use ($bhInsert) {
    try {
        call_user_func($bhInsert, 'blog_helper_log', array(
            'openid' => '',
            'action' => bh_cut($logAction, 32),
            'request_data' => '{}',
            'result' => $logResult ? 1 : 0,
            'created' => date('Y-m-d H:i:s'),
        ));
    } catch (\Throwable $e) {
        // 日志失败不影响主流程
    }
};

try {
switch ($action) {
    case 'ping':
        bh_reply(0, 'pong', array('plugin' => 'BlogHelper-Typecho', 'version' => '2027.0.2', 'protocols'=>array(2)));
        break;

    case 'steps':
        $steps = (int)$body['steps'];
        $row = array(
            'openid' => $openid,
            'steps' => $steps,
            'step_date' => date('Y-m-d'),
            'created' => date('Y-m-d H:i:s'),
        );
        try {
            call_user_func($bhInsert, 'blog_helper_wechat', $row);
            bh_reply(0, '步数同步成功');
        } catch (\Throwable $e) {
            // 旧表缺列（如覆盖升级后未重新激活）：自动补列并重试一次
            if (bh_repair_missing_column('blog_helper_wechat', $e->getMessage())) {
                try {
                    call_user_func($bhInsert, 'blog_helper_wechat', $row);
                    bh_reply(0, '步数同步成功（已自动补齐数据表缺失字段）');
                } catch (\Throwable $e2) {
                    bh_reply(500, '步数入库失败：' . '请检查插件配置及数据库');
                }
            }
            bh_reply(500, '步数入库失败：' . '请检查插件配置及数据库');
        }
        break;

    case 'status':
        $row = array(
            'openid' => $openid,
            'emoji_id' => bh_cut(bh_param($body, 'emojiId'), 32),
            'emoji_name' => bh_cut(bh_param($body, 'emojiName'), 32),
            'emoji' => bh_cut(bh_param($body, 'emoji'), 32),
            'custom_text' => bh_cut(bh_param($body, 'customText'), 100),
            'created' => date('Y-m-d H:i:s'),
        );
        try {
            call_user_func($bhInsert, 'blog_helper_status', $row);
            bh_reply(0, '状态同步成功');
        } catch (\Throwable $e) {
            if (bh_repair_missing_column('blog_helper_status', $e->getMessage())) {
                try {
                    call_user_func($bhInsert, 'blog_helper_status', $row);
                    bh_reply(0, '状态同步成功（已自动补齐数据表缺失字段）');
                } catch (\Throwable $e2) {
                    bh_reply(500, '状态入库失败：' . '请检查插件配置及数据库');
                }
            }
            bh_reply(500, '状态入库失败：' . '请检查插件配置及数据库');
        }
        break;

    case 'storys':
        bh_storys($openid, $body, $settings, $bhDal);
        break;

    default:
        bh_reply(4000, '未知错误');
}

// ---------------------------------------------------------------------------
// 6. 说说发布（storys）：下载图片本地化 → 发布为「说说分类」下的文章
// ---------------------------------------------------------------------------
} catch(Throwable $e){bh_reply(500,'博客端处理失败，请检查服务器日志');}
