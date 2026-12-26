# Blog Helper - Typecho 插件（小程序对接端）

接收「目的地-Destination博客助手」小程序推送的步数与心情状态，自动建表存储。
适用于 **经验证的 Typecho 1.2.1 / 1.3.0**（命名空间结构）；推送入口为独立文件，不依赖 Typecho 类库与路由，不依赖路由改写。

## 安装（2 分钟）

1. 把 `BlogHelper` 整个文件夹上传到网站 `usr/plugins/` 目录；
2. Typecho 后台「控制台 → 插件」启用 **Blog Helper**（启用时自动创建三张表，无需手动连数据库）：
   - `{前缀}blog_helper_wechat` 运动明细表
   - `{前缀}blog_helper_status` 心情状态明细表
   - `{前缀}blog_helper_log` 日志表
3. 进入插件设置，复制页面上显示的两项：
   - **接口地址**：`https://你的域名/usr/plugins/BlogHelper/push.php`
   - **授权密令**（启用后自动生成）
4. **说说发布**：在插件设置中填写「说说分类ID」（管理 → 分类 → 编辑页地址栏 mid=XXX），小程序「说说」发射后即发布为该分类下的文章（图片自动下载到 usr/uploads 并作为附件，含位置自定义字段）。
4. 打开小程序 →「我的」→ 粘贴这两项 → 保存 → 点「测试博客连通」，显示 pong 即全部打通。

## 验证部署

启用后用浏览器直接访问推送入口（`https://你的域名/usr/plugins/BlogHelper/push.php`），应显示
`{"code":0,"msg":"Blog Helper Typecho 插件运行正常",...}` 即部署成功；真实推送由中央服务器以 POST+签名调用，无需人工验证签名。

## 主题前端调用

心情图标已内置在插件 `assets/status/`（35 张白色线稿 PNG，与小程序一致）。
**注意：图标是白色线稿，显示时请放在深色/彩色背景上**，例如 `<img src="..." style="background:#4A5568;border-radius:20%">`。

主题模板中直接调用（`TypechoPlugin\BlogHelper\Api` 类随插件自动加载，**开头需要反斜杠**）：

```php
<?php
use TypechoPlugin\BlogHelper\Api;

// 最新步数
$s = Api::latestSteps();          // 传 openid 可取指定用户
if ($s) echo $s['steps'] . ' 步（' . $s['step_date'] . '）';

// 最新状态（含 icon_url 图标地址；emoji 推送无图标，用 $s['emoji'] 渲染字符）
$status = Api::latestStatus();
if ($status) {
    if ($status['icon_url']) {
        echo '<img src="' . htmlspecialchars($status['icon_url'], ENT_QUOTES, 'UTF-8') . '" style="background:#4A5568;border-radius:20%;width:32px;height:32px">';
    } else {
        echo htmlspecialchars($status['emoji'], ENT_QUOTES, 'UTF-8');
    }
    echo ' ' . htmlspecialchars($status['emoji_name'], ENT_QUOTES, 'UTF-8') . ' ' . htmlspecialchars($status['custom_text'], ENT_QUOTES, 'UTF-8');
}
?>
```

可用方法：`latestSteps($openid='')`、`latestStatus($openid='')`、`iconUrl($emojiId)`、`iconCode($emojiId)`。
调用示例也会显示在插件设置页，方便随时复制。

## 说明

- 推送入口保留为独立文件 `push.php`：按 Typecho 版本加载实际配置与数据库类库，不改变原推送 URL；新版本兼容性需实际测试；
- 强制 V2 HMAC 签名和持久化幂等请求收据；所有 V1 POST（包括 ping）拒绝；
- 停用插件**不删除数据表**；
- 密钥泄露处理：插件设置中清空密钥并保存 → 刷新设置页自动生成新密钥 → 同步更新小程序端；
- 主题调用类为命名空间类，模板中使用时注意开头 `\`（如 `\TypechoPlugin\BlogHelper\Api::latestSteps()`）。

## 2027 正式版升级注意事项
保留原安装目录、接口、密钥、历史数据及客户端调用方式。升级前备份数据库及插件目录，覆盖文件后检查设置、分类、发布作者和原有数据。必须先确认中央已运行 2027.0.1（自动探测与锁定 V2），然后覆盖升级本插件；无需任何协议开关。原密钥仍有效。回滚需要使用备份的兼容插件文件与中央配套版本，不能把已确认 V2 的绑定降级到 V1。
新增持久化请求收据用于防重放。对结果不确定的请求不得清除收据后盲目重发，以免重复创建文章。
图片资源仅允许合法公网 HTTP(S) 地址，禁用重定向，限制大小和像素；未验证的数据库 / CMS / PHP 版本不得宣称支持。Typecho check.php 现仅限服务器 CLI 执行，旧 error.log 禁止 Web 访问。实测范围见公开发行的兼容性报告。

## 本机兼容性验收
最终版已验证 Typecho 1.2.1/1.3.0（实际版本类库 + SQLite/Mysqli 数据库 fixture；完整 Web 安装、主题表现仍须预发布验证）。PHP 7.4 仅用于遗留兼容测试，不建议生产使用。升级后按主机运维方式重载 PHP worker/刷新 OPcache，确认原推送入口返回 `data.version: 2027.0.2`，再在小程序中用原密令测试 V2 连通及业务。不要因升级重新生成密钥。

## 已包含的 Typecho 2027.0.1 配置修复（历史）

- 使用运行中的 Typecho 核心版本决定配置编码（1.2 序列化、1.3 JSON），兼容读取既有两种格式。
- 通过核心支持的 configHandle 保存配置，不再让错误格式触发核心 JSON 合并 500。
- 停用前将原配置保留在独立 options 项 blogHelperRetainedConfig；重新启用时恢复，推送入口仍只读启用状态及原配置项。历史表、URL、签名与数据不变。
- 如果此前已使用 2027.0.0 停用导致原授权密令被 Typecho 删除，修复版无法凭空恢复旧密令。可从自己原有小程序绑定/备份中核对原密令，在修复版设置页私下恢复并测试连通，不向其他人发送密令。
- 上述修复已包含在 2027.0.2，并已通过原生管理后台及正式站点验收。

## 2027.0.2 严格协议正式版

先升级中央服务器，再安装本插件。所有 POST（包括 ping）必须 V2；原路径、配置、密钥和历史数据不变。本版本已通过最终隔离回归及维护者正式站点验收；每个独立站点仍需自行验证。

**升级顺序：中央 2027.0.1 先行；原小程序不变。使用已升级的托管中央服务无需自行安装中央。保留原密令、配置及历史数据，不要卸载后重装。WordPress REST 路径中的 v1 不是消息协议版本。**
