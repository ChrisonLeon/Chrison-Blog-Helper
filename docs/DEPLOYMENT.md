# 安装部署、增量迁移与回滚

## 环境
中央推荐 PHP 8.2–8.4、MySQL 8 或 MariaDB 10.11（本机 PHP 8.2.37、8.3.38、8.4.29 + MariaDB 10.11.20 扩展回归全部通过；Oracle MySQL 8.0.46 + PHP 8.3.38 完整回归与有限并发测试通过；Nginx 1.30.6 + PHP 8.4.29 + MySQL 5.7.40 或 8.4.13 均实测通过，5.7 非长期生产推荐）；扩展 PDO/pdo_mysql、curl、openssl、mbstring、fileinfo、GD（推荐）、EXIF（可选）。Apache 或 Nginx + PHP-FPM；TLS；上传 10MB / POST 12MB；说说同步链路建议 PHP/FPM/代理超时 ≥90秒。小程序、旧服务和生产库均无需在本机测试时暴露。
插件代码目标 PHP 7.4+，需按 CMS 版本矩阵实际验证。PHP 7.4 已停止安全维护，仅用于遗留兼容测试，不建议生产使用。禁止将尚未验收的组合声明为支持。

## 新安装
1. 将 server 目录作为站点根（不要把项目根、tests、dist 暴露 Web）。
2. 复制 cbh-config.example.php 为 cbh-config.php；配置独立数据库、原微信 AppID/AppSecret、正确的 public_base_url（如 https://helper.example.com）。保护配置权限。
3. CLI 执行 php bin/migrate.php。浏览器 install.php 已安全禁用，防止匿名建库/凭据覆盖。迁移账号需要 CREATE/ALTER，运行账号需业务 SELECT/INSERT/UPDATE/DELETE（插件自动建表需相应权限）。
4. CLI 创建管理员，密码至少 12 字节，避免命令行参数/历史记录明文：

       read -rs ADMIN_PASSWORD
       printf '%s\n' "$ADMIN_PASSWORD" | php bin/create-admin.php admin
       unset ADMIN_PASSWORD

5. 确保 storage、uploads 可写，PHP 代码目录只读，管理后台 cookie 默认仅 HTTPS，不应关闭。
6. Apache 使用内置 .htaccess，启用 rewrite/headers 和 AllowOverride；Nginx 参考 server/deploy/nginx.conf.example，必须先验证私有路径、上传目录 PHP 不可执行、任意配置/日志不可直接下载。
7. 访问 health 与 /admin/，完成隔离测试后再绑定域名。保持微信 request/uploadFile 合法域名原样。
8. 配置 Web 服务器的访问日志，不记录完整请求体、不在 URL 传 token/secret；限制外连网络到公网并在网关隔离云元数据地址。

## 从中央 2027.0.1 升级至 2027.0.2

此维护版仅更新中央后台及中央版本标记。对已运行 2027.0.1 的站点，备份并核对原版本后可仅替换 server/core.php、server/admin/index.php、server/admin/style.css（相对于中央站点根目录为 core.php、admin/index.php、admin/style.css）。三个文件升级前后均应校验； PHP CLI lint 后按独立站点方式生效，检查三个 health 路由均报 2027.0.2，后台登录、用户分类、两个时间排序、业务日志及敏感路径保护。原 schema 无新增迁移要求，不要覆盖配置、上传、存量会话或其他同站模块；两个插件无需重新安装。异常时恢复备份的三个文件并复查服务，不回退数据库中的新数据。

若从 2027 年度重构前的旧中央升级，按下节完整升级流程执行。

## 旧服务原地升级（每个站点独立备份与验收）
1. 将生产 MySQL 一致性备份（例如 mysqldump --single-transaction）、cbh-config.php/config.php、uploads、moods、storage、旧代码和 Nginx/Apache 配置备份到受保护目录，记录校验和。备份含凭证和私有数据，限授权人员。
2. 先用生产备份的脱敏克隆库在隔离环境执行迁移、核对原表数量与样本数据。检查 prefix/charset/版本、现有 cbh_* schema 是否和源码一致。
3. 新版部署目录放好原配置、资源。新增 public_base_url、HTTPS cookie 配置；原 db/wx/secret/token/session_key 不重新生成。保留原 uploads 文件路径和 URL。
4. 新服务 CLI 执行 php bin/migrate.php：创建缺少的旧表，新增 2027 表，按白名单加少数历史缺列；原关键列缺失则停止。无 DROP、TRUNCATE、历史数据删除。DDL 不能整体回滚，需备份和低峰窗口；核对迁移日志。
5. 本地和必要的私有恢复/迁移演练验收后，低峰短暂停写、同步增量备份、原域名原路径切换新版。检查三路由、旧微信登录/运动/心情/说说/图片、config/get/save/test；旧插件由中央自动协商 V1，已确认 V2 的绑定保持 V2。
6. 先升级一个自有博客插件并验证，随后逐站升级。保留原插件目录名、启用状态、配置、密令及数据表；替换代码后按主机运维方式平滑重载 PHP-FPM worker 或刷新 OPcache，再确认插件原推送地址的 GET 状态返回对应版本（Typecho 2027.0.2 / WordPress 2027.0.1），使用原密令验证连通。新版中央 2027.0.1 及后续维护版自动识别协议，必须先升级中央再升级强制 V2 的插件。不重新生成密令、不清理历史数据；旧插件无需同时升级。参见 [发行说明](PUBLIC-RELEASE-2027.0.2.md)。
7. 监控 HTTP/PHP-FPM 错误、数据库连接、转发状态、延迟和图片占用。保留旧代码与增量迁移后的数据。禁止将测试配置投入生产。

## 旧端点安全收紧
SSRF 防御默认只访问可解析的公网 IPv4，TLS 校验、DNS 解析地址固定、无代理、无重定向、默认标准端口；确有公共非标准端口可在 security.allowed_public_ports 明确配置（整数数组）。私网、环回、云元数据、特殊网段、非 HTTP(S) 拒绝；IPv6-only 站点暂不支持。切换前核对真实用户绑定，原先依赖重定向时应将 API URL 更新为最终地址。HTTP 默认禁止，可保留原 allow_http 设定；HTTPS 强烈推荐。
Typecho check.php 限服务器 CLI，旧 error.log 不再作为 Web 可见诊断；详细信息仅授权管理后台。旧日志中可能已有敏感数据，应按组织保留策略归档并保护，不由程序主动删除历史数据库日志。
管理后台图片资源仅浏览，支持缩略图、原图预览、缩放、复制原图链接与新窗口打开，避免删除导致旧文章丢图。缩略图需管理员登录、GD 可用，并限制文件路径、读取大小和像素；超大或损坏图片仍提供原图链接。管理员配置项（数据库、微信密钥、TLS、网络策略）不允许通过 Web 改写；通过配置文件变更。系统支持密码更新、会话撤销、用户暂停/恢复、逐站协议状态与重新探测（无强制降级开关）。

## 回滚
1. 暂停新请求，记录任务 sending/uncertain 状态及近期已发布文章；不要自动重发。
2. 新版插件没有 V1 开关，已验证 V2 的绑定不能手动降级。优先修复或回滚到仍支持 V2 的兼容插件版本；若必须恢复旧中央，需要先确认所有新版插件都有可用的匹配协议版本，暂停受影响绑定，并进行独立恢复演练。不要把旧中央直接与强制 V2 插件组合，也不要删除 V2 能力或请求收据以强制降级。
3. 将旧代码切回原域名/目录，保留升级后的业务表、图片及配置；新增 2027 表不影响旧代码。
4. 不要在回滚时用旧数据库覆盖上线后新增的真实数据。仅在明确需恢复且有停写窗口时，从备份恢复到新库再核对差异。
5. 恢复前后核验完整接口及博客数据，确认正常再恢复流量。

## 高可用与性能
当前实现支持独立 PHP-FPM worker、PDO 原生预处理、分页查询、DB 原子限流、任务记录及有界并行图片下载。隔离 MySQL 8.0.46 本机有限并发测试已取得吞吐/延迟采样（详见 [兼容性报告](PUBLIC-COMPATIBILITY.md)），不能代表公网或生产容量；实际生产性能仍需压测。多节点部署需共享 MySQL、共享 uploads（保持既有 URL）、统一时钟、共享管理会话存储或粘性会话；Nginx 限流与 WAF、备份、告警、实例健康检查、MySQL 主从/高可用属于部署配置，不能仅凭代码声称已实现生产高可用。

## 宝塔及已有站点
采用现有受支持的 PHP-FPM 与数据库实例时，不必同时升级整个主机。新站点只把 server 目录作为 Web 根；已有站点若承担其他业务，先核对共享文件、路由及任务，再仅替换新版中央的代码，不整站覆盖、不删除旧模块。已有图片路径可能不符合新上传规则：迁移前盘点并核验历史 URL，为合法历史静态图片增加最窄的专用只读规则；禁止任意路径或 PHP 执行。示例 Nginx 文件需结合现有 location 优先级、PHP socket 和历史资源布局调整，先 nginx -t 再 reload。保留原配置和回滚副本，不要复制他人的生产专用脚本。

## 发布验收
首次安装或升级后检查三个 health 入口返回相应版本、后台登录及私有目录拦截。使用授权测试账号核验真实小程序登录、运动、心情、说说（含图片）、博客连通与后台任务协议、结果和防重复。原地址、密令和历史数据必须保留；无真实凭据时仅做隔离测试。
