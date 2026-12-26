# Chrison Blog Helper 2027 — 正式发行说明

发行批次：2027.0.2（仅中央服务器更新；Typecho 与 WordPress 安装包继续沿用已验证版本）。

| 组件 | 版本 | 独立安装包 |
|---|---|---|
| 中央服务器 | 2027.0.2 | Chrison-Blog-Helper-Server-2027.0.2.zip |
| Typecho | 2027.0.2 | BlogHelper-Typecho-2027.0.2.zip |
| WordPress | 2027.0.1 | BlogHelper-WordPress-2027.0.1.zip |

## 重要升级顺序

中央先行，插件分批。使用现有托管中央服务的博客用户无需自建服务器；确认中央已升级即可安装对应的新版博客插件。自建用户必须先升级中央，再升级博客插件。原微信小程序不需要更新。

- 新中央自动探测 V2，验证签名回执后锁定该绑定；仅明确确认旧接口时才使用 V1。
- V1 只为存量旧插件/旧第三方接入保留。新 Typecho 与 WordPress 插件所有 POST（含 ping）强制 V2，没有手动开关或旧签名回退。
- WordPress 原 `/wp-json/blog-helper/v1/push` 不变，路径中的 v1 不代表消息协议版本。
- 保留原密令、配置、历史数据、图片 URL、前端函数、短代码、微信运动、心情和说说发布。不要因升级重新生成授权密令。
- 安全异常、网络故障、无效签名不会触发协议降级。旧接口不能保证与 V2 等同的防重能力。

## 2027.0.2 中央后台优化

- 仪表盘待核对任务细分；业务转发、任务及日志状态中文化。
- 已绑定博客、未完成绑定、仅登录用户三分类与去重人数核对。
- 创建时间/最近推送时间降序，先全局排序再分页；管理操作保留筛选与排序。
- 已有 2027.0.1 中央无需数据库迁移或插件重装，保留配置、会话、历史、资源。

## 2027 年度重构功能（保留）

- PHP + MySQL 模块化中央服务，原小程序接口及三种路由保持不变；数据库增量迁移。
- 中央管理后台：用户与博客绑定、业务记录、数据统计、推送任务、失败审计、安全重试、服务状态、日志及只读图片预览。
- SSRF 出站限制、请求校验、限流、凭证脱敏、图片安全、V2 HMAC 请求及回执、持久化幂等处理。
- Typecho 原生插件配置保存、停用再启用及数据库兼容完善；WordPress REST、媒体库、分类、标签、作者、短代码及模板 API 保留。
- AdminBeautify 卡片与第三方接入文档保留，新增隔离回归与 GitHub Actions 工作流。

## 已验证与限制

2027.0.1 基础版本 22 组最终隔离测试通过：5 组中央服务器/数据库环境及 17 组 CMS 版本、数据库、配置、升级与交叉兼容测试。维护者已逐项确认三个组件各九项正式业务验收全部通过（含强制 V2、历史数据与防重复）。后台三次补丁在 PHP 8.4.29 / MySQL 5.7.40 / Nginx 1.30.6 的隔离回归通过，并通过正式后台人工验收；2027.0.2 将其合并并更新中央版本标记。详见 [兼容性与测试范围](docs/PUBLIC-COMPATIBILITY.md)。不代表所有软件版本、主题、网络和负载环境均支持。

安装前请阅读 [安装、升级与回滚](docs/DEPLOYMENT.md) 和 [接口说明](docs/API.md)，并校验 SHA256SUMS。三个安装包独立下载，不需要全部安装。新版中央与已验收后台补丁代码一致，另更新中央版本标记；通用配置模板和公开文档保留，两个插件沿用上一版本的内容。

## 开发与测试

目录：server/、blog-connectors/、ab-admin-card/、shared/、tests/、scripts/。在隔离 Docker 环境运行：

```bash
bash scripts/test-central-matrix.sh
bash scripts/test-final-local.sh
bash scripts/test-cms-docker.sh matrix
bash scripts/test-cms-docker.sh mysql
```

旧版交叉/原地升级测试必须另行提供授权、只读旧源码目录 `CBH_LEGACY_ROOT`，不随源码发布真实数据；可选 `CBH_MINIPROGRAM_ROOT` 对照小程序路由。测试仅使用合成凭据，禁止用于生产。GitHub Actions 在新标签通过 CI 后执行固定版本签入检查、打包、下载校验及 Release 发布；不会自动部署生产服务器。旧仓库的 typecho/、wordpress/、other/ 源码已移至 blog-connectors/，原标签与旧发行版本仍保留。固定名称下载资产 BlogHelper-Typecho.zip、BlogHelper-WordPress.zip 和 BlogHelper-Other-API-Docs.zip 继续提供。
