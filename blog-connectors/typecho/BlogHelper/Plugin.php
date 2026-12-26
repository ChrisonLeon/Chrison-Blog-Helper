<?php
/**
 * Blog Helper - 一键接收「目的地-Destination博客助手」小程序推送的微信运动步数与心情状态，自动建表存储，支持主题调用展示。<br>
 * 启用即完成数据表创建；推送入口为独立文件 <b>/usr/plugins/BlogHelper/push.php</b>（不依赖 Typecho 类库，不受版本升级影响）。<br>
 * 插件说明与文档：<a href="https://chrison.cn/work/520.html" target="_blank">chrison.cn/work/520.html</a>
 *
 * @package BlogHelper
 * @author Chrison
 * @version 2027.0.2
 * @link https://chrison.cn
 */

namespace TypechoPlugin\BlogHelper;

use Typecho\Db;
use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/* 致命错误日志：启用/加载过程中若发生致命错误，把原因写入插件目录 error.log，便于排查 */
if (!function_exists(__NAMESPACE__ . '\bh_fatal_log')) {
    function bh_fatal_log($message)
    {
        $event=explode('：',(string)$message,2)[0];
        if(strpos($event,'FATAL')===0)$event='fatal error';
        error_log('[BlogHelper] '.substr(preg_replace('/[^a-zA-Z0-9_ .()\x80-\xFF-]/','',$event),0,120));
    }

    register_shutdown_function(function () {
        $e = error_get_last();
        if ($e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
            bh_fatal_log('FATAL ' . $e['message'] . ' @ ' . $e['file'] . ':' . $e['line']);
        }
    });


}

/**
 * 适用于 Typecho 1.2 / 1.3+
 * 说明：不调用 Helper/路由等版本敏感 API，推送入口由独立的 push.php 承接，最大化兼容性。
 * 注意：implements 必须写短名称 PluginInterface（配合 use 导入）——Typecho 的插件
 * 元数据解析基于 token 扫描，只识别 T_STRING 形式的“PluginInterface”；完全限定名
 * 在 PHP 8.0+ 是 T_NAME_FULLY_QUALIFIED 单一 token，会导致插件被误判为“即插即用”。
 */
class Plugin implements PluginInterface
{
    /** 推送入口路径（独立文件，不依赖 Typecho 类库与路由） */
    private const SETTINGS_OPTION = 'plugin:BlogHelper';
    // Typecho deletes plugin:BlogHelper on deactivate. This separate site option survives.
    private const RETAINED_OPTION = 'blogHelperRetainedConfig';

    const PUSH_PATH = '/usr/plugins/BlogHelper/push.php';

    /**
     * 激活插件：创建三张数据表（日志表 / 运动明细表 / 心情状态明细表）
     */
    public static function activate()
    {
        bh_fatal_log('activate 开始');
        $tableMessage = '';
        try {
            self::normalizeConfig();
        } catch (\Throwable $e) {
            bh_fatal_log('activate 配置迁移失败');
            throw new \Typecho\Plugin\Exception('Blog Helper 配置无法迁移，原数据未删除。请检查数据库及插件设置。');
        }
        try {
            self::createTables();
            self::ensureColumns();
            $tableMessage = '数据表创建与结构校验完成。';
            bh_fatal_log('activate 建表完成');
        } catch (\Throwable $e) {
            // 建表失败不中断启用（可手动执行 SQL 补建）
            $tableMessage = '数据表创建失败：' . $e->getMessage() . '（可稍后手动建表）。';
            bh_fatal_log('activate 建表失败：' . $e->getMessage());
        }

        bh_fatal_log('activate 完成');
        return 'Blog Helper 已启用。' . $tableMessage
            . '推送接口地址为 https://你的域名' . self::PUSH_PATH
            . '，请到插件设置中复制「接口地址」与「授权密令」填入小程序完成对接。';
    }

    /**
     * 停用插件：数据表保留，不删除用户数据
     */
    public static function deactivate()
    {
        try {
            $settings = self::readSettingsOption(self::SETTINGS_OPTION);
            if ($settings !== null && $settings !== array()) {
                self::writeOption(self::RETAINED_OPTION, self::encodeRetained($settings));
            }
        } catch (\Throwable $e) {
            bh_fatal_log('deactivate 配置保留失败');
            // The CMS has not deleted options yet. Abort rather than silently lose a key.
            throw new \Typecho\Plugin\Exception('Blog Helper 无法备份配置，已取消停用，请先检查数据库。');
        }
        return 'Blog Helper 已停用，数据表、授权密令及配置均已保留。';
    }

    /**
     * 插件设置面板
     */
    public static function config($form)
    {
        $secret = self::secretKey();

        $description = '把下面两项填入小程序「我的」页即可完成对接：<br>'
            . '接口地址：<b>' . htmlspecialchars(self::apiUrl(),ENT_QUOTES,'UTF-8') . '</b><br>'
            . '授权密令：<b>' . htmlspecialchars($secret,ENT_QUOTES,'UTF-8') . '</b><br>'
            . '密钥已自动生成并保存；也可手动改成自定义密钥（改后需同步更新小程序端）。如怀疑泄露：清空并保存，保存时会生成新密钥，请谨慎操作。';

        $usage = '<br><br><b>📖 完整使用文档</b>：<a href="https://chrison.cn/work/520.html" target="_blank">chrison.cn/work/520.html</a>（新标签打开）<br><br>'
            . '<b>前端调用（主题模板中使用，可直接复制）</b><br>'
            . '最新步数：<br>'
            . '<code style="display:block;white-space:pre-wrap;word-break:break-all;background:#f6f8fa;padding:8px;border-radius:6px;">'
            . htmlspecialchars('<?php $s = \TypechoPlugin\BlogHelper\Api::latestSteps(); echo $s ? $s[\'steps\'] . \' 步（\' . $s[\'step_date\'] . \'）\' : \'暂无步数\'; ?>')
            . '</code>'
            . '最新状态（图标 + 名称）：'
            . '<code style="display:block;white-space:pre-wrap;word-break:break-all;background:#f6f8fa;padding:8px;border-radius:6px;">'
            . htmlspecialchars('<?php $s = \TypechoPlugin\BlogHelper\Api::latestStatus(); if ($s) { echo $s[\'icon_url\'] ? \'<img src="\' . $s[\'icon_url\'] . \'" style="background:#4A5568;border-radius:20%;width:32px;height:32px">\' : $s[\'emoji\']; echo \' \' . $s[\'emoji_name\']; } ?>')
            . '</code>'
            . '说明：心情图标已内置（assets/status/，白色线稿），显示时请放在深色/彩色背景上；'
            . '可用 \TypechoPlugin\BlogHelper\Api::iconCode($emojiId) / iconUrl($emojiId) 解析图标地址。<br><br>'
            . '<b>小程序二维码（微信扫码使用）</b><br>'
            . '<img src="' . self::assetUrl('qrcode.jpeg') . '" alt="小程序码" style="width:160px;height:160px;border-radius:8px" /><br>'
            . '环境自检：浏览器访问 <b>' . self::apiUrl() . '</b>（推送入口）与 <b>/usr/plugins/BlogHelper/check.php</b>；'
            . '诊断仅限服务器管理员执行 php check.php；事件记录在 PHP 错误日志中。';

        $element = new Form\Element\Text(
            'secret_key',
            null,
            $secret,
            '接口保护密钥（授权密令）',
            $description . $usage
        );
        $element->addRule('minLength', '授权密令至少需要 16 个字符；留空则生成新密令。', 16);
        $form->addInput($element);

        $midElement = new Form\Element\Text(
            'storys_mid',
            null,
            isset(self::pluginSettings()['storys_mid']) ? self::pluginSettings()['storys_mid'] : '',
            '说说分类ID（发射说说必填）',
            '在「管理 → 分类」中进入分类编辑页，地址栏 mid=XXX 即为分类ID。'
            . '说说会发布为该分类下的文章；留空则说说无法发射（小程序会提示）。'
        );
        $form->addInput($midElement);

        $lightboxElement = new Form\Element\Radio(
            'lightbox',
            array('1' => '开启', '0' => '关闭'),
            isset(self::pluginSettings()['lightbox']) ? (string)self::pluginSettings()['lightbox'] : '1',
            '说说图片点击查看原图（灯箱链接）',
            '开启后，说说文章里的图片会包一层指向原图的链接：主题自带灯箱时会接管弹出大图；'
            . '无灯箱的主题点击则在浏览器新标签页打开原图。关闭则图片不可点击。'
            . '注意：该开关只影响之后新发射的说说，已发布文章内容不变。'
        );
        $form->addInput($lightboxElement);
        // Typecho hydrates every historical option key into its matching form element.
        // Hidden compatibility field only; stored/submitted values cannot alter V2 enforcement.
        $form->addInput(new Form\Element\Hidden('require_v2',null,'1'));
        $form->addInput(new Form\Element\Text('storys_author',null,(string)(self::pluginSettings()['storys_author']??1),'说说发布作者 UID','必须是站点管理员或编辑。'));
    }

    public static function personalConfig($form)
    {
    }

    /**
     * 获取（或生成并持久化）授权密钥，保证同一博客密钥稳定
     */
    public static function secretKey()
    {
        $settings = self::readSettingsOption(self::SETTINGS_OPTION);
        if ($settings === null || !$settings) {
            $settings = self::readSettingsOption(self::RETAINED_OPTION) ?? array();
            if ($settings) {
                self::writeOption(self::SETTINGS_OPTION, self::encodeSettings($settings));
            }
        }
        $secret = isset($settings['secret_key']) && is_string($settings['secret_key']) ? $settings['secret_key'] : '';
        if (strlen($secret) >= 16) {
            return $secret;
        }

        $secret = self::randHex(16);
        self::persistSecret($secret);
        return $secret;
    }

    /**
     * 解码插件配置：Typecho 1.3+ 存 JSON；兼容读取旧版的 serialize 格式
     */
    public static function decodeSettings($value)
    {
        $decoded = json_decode((string)$value, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        $legacy = @unserialize((string)$value,array('allowed_classes'=>false));
        return is_array($legacy) ? $legacy : array();
    }

    /**
     * Typecho 1.2 uses PHP serialization; 1.3 uses JSON. Read both, but write
     * the format required by the running core, not a synthetic "version" DB option.
     */
    private static function encodeSettings(array $settings)
    {
        $version = defined('Typecho\\Common::VERSION') ? (string) constant('Typecho\\Common::VERSION') : '';
        if ($version === '') {
            $version = self::optionValue('generator');
        }
        if (!preg_match('/(\d+)\.(\d+)/', $version, $match)) {
            throw new \RuntimeException('Unknown Typecho core version');
        }
        return version_compare($match[1] . '.' . $match[2], '1.3', '>=')
            ? self::encodeRetained($settings) : serialize($settings);
    }

    private static function encodeRetained(array $settings)
    {
        $value = json_encode($settings, JSON_UNESCAPED_UNICODE);
        if ($value === false) {
            throw new \RuntimeException('Invalid plugin config encoding');
        }
        return $value;
    }

    private static function optionRow($name)
    {
        $db = Db::get();
        return $db->fetchRow($db->select()->from('table.options')
            ->where('name = ?', $name)->where('user = ?', 0));
    }

    private static function readSettingsOption($name)
    {
        $row = self::optionRow($name);
        if (!$row) {
            return null;
        }
        $raw = (string)$row['value'];
        $settings = self::decodeSettings($raw);
        if (!$settings && !in_array(trim($raw), array('', '[]', '{}', 'a:0:{}'), true)) {
            throw new \RuntimeException('Invalid stored plugin config');
        }
        return $settings;
    }

    private static function writeOption($name, $value)
    {
        $db = Db::get();
        $row = self::optionRow($name);
        if ($row) {
            if ((string)$row['value'] !== $value) {
                $db->query($db->update('table.options')->rows(array('value' => $value))
                    ->where('name = ?', $name)->where('user = ?', 0));
            }
        } else {
            $db->query($db->insert('table.options')->rows(array(
                'name' => $name, 'value' => $value, 'user' => 0)));
        }
    }

    /** Read the active options only; the retained config never authorizes disabled pushes. */
    public static function pluginSettings()
    {
        try {
            return self::readSettingsOption(self::SETTINGS_OPTION) ?? array();
        } catch (\Throwable $e) {
            bh_fatal_log('pluginSettings 读取失败');
            return array();
        }
    }

    private static function normalizeConfig()
    {
        $settings = self::readSettingsOption(self::SETTINGS_OPTION);
        if ($settings === null || !$settings) {
            $settings = self::readSettingsOption(self::RETAINED_OPTION) ?? array();
        }
        if ($settings) {
            self::writeOption(self::SETTINGS_OPTION, self::encodeSettings($settings));
        }
    }

    /**
     * Typecho's native configPlugin() merges JSON on 1.3, but an existing
     * serialized/malformed option can crash that merge. Handle this plugin's
     * configuration via the native configHandle extension point on both cores.
     */
    public static function configHandle($settings, $isInit = false)
    {
        try {
            if (!is_array($settings)) {
                throw new \RuntimeException('Invalid submitted settings');
            }
            $current = self::readSettingsOption(self::SETTINGS_OPTION);
            if ($current === null || !$current) {
                $current = self::readSettingsOption(self::RETAINED_OPTION) ?? array();
            }
            foreach (array('secret_key', 'storys_mid', 'lightbox', 'storys_author') as $key) {
                if (array_key_exists($key, $settings) && is_scalar($settings[$key])) {
                    $current[$key] = (string)$settings[$key];
                }
            }
            $current['require_v2'] = '1';
            $secret = $current['secret_key'] ?? '';
            if ($secret === '') {
                $current['secret_key'] = self::randHex(16);
            } elseif (!is_string($secret) || strlen($secret) < 16) {
                throw new \RuntimeException('Invalid authorization key');
            }
            self::writeOption(self::SETTINGS_OPTION, self::encodeSettings($current));
            // Save the same configuration for future deactivate/reactivate.
            self::writeOption(self::RETAINED_OPTION, self::encodeRetained($current));
        } catch (\Throwable $e) {
            bh_fatal_log('configHandle 保存失败');
            throw new \Typecho\Plugin\Exception('Blog Helper 配置保存失败，请检查配置及数据库。');
        }
    }

    private static function persistSecret($secret)
    {
        // Do not overwrite invalid or unreadable existing data with a new key.
        $settings = self::readSettingsOption(self::SETTINGS_OPTION) ?? array();
        $settings['secret_key'] = $secret;
        self::writeOption(self::SETTINGS_OPTION, self::encodeSettings($settings));
        self::writeOption(self::RETAINED_OPTION, self::encodeRetained($settings));
    }

    private static function optionValue($name)
    {
        try {
            $row = self::optionRow($name);
            return $row ? (string)$row['value'] : '';
        } catch (\Throwable $e) {
            bh_fatal_log('optionValue 读取失败');
            return '';
        }
    }

    /**
     * 插件资源文件 URL（assets/ 下）
     */
    public static function assetUrl($file)
    {
        $pluginUrl = self::optionValue('pluginUrl');
        if ($pluginUrl === '') {
            $pluginUrl = rtrim(self::optionValue('siteUrl'), '/') . '/usr/plugins';
        }
        return rtrim($pluginUrl, '/') . '/BlogHelper/assets/' . ltrim($file, '/');
    }

    /**
     * 推送接口完整地址（站点地址从 options 表读取，不依赖其他组件）
     */
    public static function apiUrl()
    {
        $siteUrl = rtrim(self::optionValue('siteUrl'), '/');
        return $siteUrl . self::PUSH_PATH;
    }

    /**
     * 创建数据表（表名带 blog_helper_ 特色前缀 + Typecho 全局前缀，避免冲突）
     */
    private static function createTables()
    {
        $db = Db::get();
        $prefix = $db->getPrefix();
        bh_fatal_log('createTables 开始，前缀：' . $prefix);

        // 建表语句按数据库适配器选择：MySQL（InnoDB + utf8mb4，支持 emoji）/ SQLite 等
        $adapterName = '';
        try {
            $adapterName = (string)$db->getAdapterName();
        } catch (\Throwable $e) {
        }
        $isMysql = stripos($adapterName, 'mysql') !== false || $adapterName === '';

        if ($isMysql) {
            $queries = array(
                "CREATE TABLE IF NOT EXISTS `{$prefix}blog_helper_wechat` (
                    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `openid` VARCHAR(64) NOT NULL,
                    `steps` INT UNSIGNED NOT NULL DEFAULT 0,
                    `step_date` DATE NOT NULL,
                    `created` DATETIME NOT NULL,
                    PRIMARY KEY (`id`),
                    KEY `idx_created` (`created`),
                    KEY `idx_openid` (`openid`)
                ) DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS `{$prefix}blog_helper_status` (
                    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `openid` VARCHAR(64) NOT NULL,
                    `emoji_id` VARCHAR(32) NOT NULL DEFAULT '',
                    `emoji_name` VARCHAR(32) NOT NULL DEFAULT '',
                    `emoji` VARCHAR(32) NOT NULL DEFAULT '',
                    `custom_text` VARCHAR(100) NOT NULL DEFAULT '',
                    `created` DATETIME NOT NULL,
                    PRIMARY KEY (`id`),
                    KEY `idx_created` (`created`),
                    KEY `idx_openid` (`openid`)
                ) DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS `{$prefix}blog_helper_log` (
                    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `openid` VARCHAR(64) NOT NULL DEFAULT '',
                    `action` VARCHAR(32) NOT NULL DEFAULT '',
                    `request_data` TEXT NULL,
                    `result` TINYINT NOT NULL DEFAULT 0,
                    `created` DATETIME NOT NULL,
                    PRIMARY KEY (`id`),
                    KEY `idx_created` (`created`)
                ) DEFAULT CHARSET=utf8mb4",
            );
        } else {
            $queries = array(
                "CREATE TABLE IF NOT EXISTS {$prefix}blog_helper_wechat (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    openid VARCHAR(64) NOT NULL,
                    steps INTEGER NOT NULL DEFAULT 0,
                    step_date DATE NOT NULL,
                    created DATETIME NOT NULL
                )",
                "CREATE TABLE IF NOT EXISTS {$prefix}blog_helper_status (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    openid VARCHAR(64) NOT NULL,
                    emoji_id VARCHAR(32) NOT NULL DEFAULT '',
                    emoji_name VARCHAR(32) NOT NULL DEFAULT '',
                    emoji VARCHAR(32) NOT NULL DEFAULT '',
                    custom_text VARCHAR(100) NOT NULL DEFAULT '',
                    created DATETIME NOT NULL
                )",
                "CREATE TABLE IF NOT EXISTS {$prefix}blog_helper_log (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    openid VARCHAR(64) NOT NULL DEFAULT '',
                    action VARCHAR(32) NOT NULL DEFAULT '',
                    request_data TEXT NULL,
                    result INTEGER NOT NULL DEFAULT 0,
                    created DATETIME NOT NULL
                )",
            );
        }

        foreach ($queries as $query) {
            try {
                $db->query($query);
            } catch (\Throwable $e) {
                // 表已存在等情况忽略，保证激活流程不中断
                bh_fatal_log('createTables 忽略：' . $e->getMessage());
            }
        }
    }

    /**
     * 期望的表字段清单（表名 => 字段 => [MySQL 定义, SQLite 定义]）
     * 供 ensureColumns 对旧表做结构自检：插件只覆盖文件升级时（未停用/启用），
     * CREATE TABLE IF NOT EXISTS 不会给已存在的表补列，缺失字段会导致入库失败。
     * NOT NULL 一律带默认值：SQLite 硬性要求，同时兼容 MySQL 严格模式。
     */
    private static function expectedColumns()
    {
        return array(
            'blog_helper_wechat' => array(
                'openid'    => array("VARCHAR(64) NOT NULL DEFAULT ''", "VARCHAR(64) NOT NULL DEFAULT ''"),
                'steps'     => array('INT UNSIGNED NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'),
                'step_date' => array("DATE NOT NULL DEFAULT '1970-01-01'", "DATE NOT NULL DEFAULT '1970-01-01'"),
                'created'   => array("DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00'", "DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00'"),
            ),
            'blog_helper_status' => array(
                'openid'      => array("VARCHAR(64) NOT NULL DEFAULT ''", "VARCHAR(64) NOT NULL DEFAULT ''"),
                'emoji_id'    => array("VARCHAR(32) NOT NULL DEFAULT ''", "VARCHAR(32) NOT NULL DEFAULT ''"),
                'emoji_name'  => array("VARCHAR(32) NOT NULL DEFAULT ''", "VARCHAR(32) NOT NULL DEFAULT ''"),
                'emoji'       => array("VARCHAR(32) NOT NULL DEFAULT ''", "VARCHAR(32) NOT NULL DEFAULT ''"),
                'custom_text' => array("VARCHAR(100) NOT NULL DEFAULT ''", "VARCHAR(100) NOT NULL DEFAULT ''"),
                'created'     => array("DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00'", "DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00'"),
            ),
            'blog_helper_log' => array(
                'openid'       => array("VARCHAR(64) NOT NULL DEFAULT ''", "VARCHAR(64) NOT NULL DEFAULT ''"),
                'action'       => array("VARCHAR(32) NOT NULL DEFAULT ''", "VARCHAR(32) NOT NULL DEFAULT ''"),
                'request_data' => array('TEXT NULL', 'TEXT'),
                'result'       => array('TINYINT NOT NULL DEFAULT 0', 'INTEGER NOT NULL DEFAULT 0'),
                'created'      => array("DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00'", "DATETIME NOT NULL DEFAULT '1970-01-01 00:00:00'"),
            ),
        );
    }

    /**
     * 读取表的现有字段名列表；表不存在或读取失败时返回 null（交由建表/重试流程处理）
     */
    private static function tableColumns($db, $fullTableName, $isMysql)
    {
        try {
            $rows = $isMysql
                ? $db->fetchAll('SHOW COLUMNS FROM `' . $fullTableName . '`')
                : $db->fetchAll('PRAGMA table_info("' . $fullTableName . '")');
        } catch (\Throwable $e) {
            bh_fatal_log('ensureColumns 读取表结构失败 ' . $fullTableName . '：' . $e->getMessage());
            return null;
        }
        $cols = array();
        foreach ($rows as $row) {
            if (isset($row['Field'])) {
                $cols[] = $row['Field'];
            } elseif (isset($row['name'])) {
                $cols[] = $row['name'];
            }
        }
        return $cols;
    }

    /**
     * 结构自检：给旧版数据表补齐缺失字段（ALTER ADD COLUMN），失败不中断激活
     */
    private static function ensureColumns()
    {
        $db = Db::get();
        $prefix = $db->getPrefix();
        $adapterName = '';
        try {
            $adapterName = (string)$db->getAdapterName();
        } catch (\Throwable $e) {
        }
        $isMysql = stripos($adapterName, 'mysql') !== false || $adapterName === '';

        foreach (self::expectedColumns() as $table => $columns) {
            $existing = self::tableColumns($db, $prefix . $table, $isMysql);
            if ($existing === null) {
                continue; // 表不存在时由 createTables 负责创建
            }
            foreach ($columns as $column => $defs) {
                if (in_array($column, $existing, true)) {
                    continue;
                }
                $qt = $isMysql ? '`' : '"';
                try {
                    $db->query('ALTER TABLE ' . $qt . $prefix . $table . $qt
                        . ' ADD COLUMN ' . $qt . $column . $qt . ' ' . ($isMysql ? $defs[0] : $defs[1]));
                    bh_fatal_log('ensureColumns 已补列 ' . $table . '.' . $column);
                } catch (\Throwable $e) {
                    bh_fatal_log('ensureColumns 补列失败 ' . $table . '.' . $column . '：' . $e->getMessage());
                }
            }
        }
    }

    /**
     * 随机 hex 字符串
     */
    private static function randHex($bytes = 16)
    {
        if (function_exists('random_bytes')) {
            return bin2hex(random_bytes($bytes));
        }
        if (function_exists('openssl_random_pseudo_bytes')) {
            return bin2hex(openssl_random_pseudo_bytes($bytes));
        }
        return substr(md5(uniqid(mt_rand(), true)), 0, $bytes * 2);
    }
}
