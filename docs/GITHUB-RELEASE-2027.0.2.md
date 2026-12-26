# Chrison Blog Helper 2027.0.2 — 中央后台维护版

本次发行仅更新中央服务器。Typecho 2027.0.2 与 WordPress 2027.0.1 保持原版本及安装包内容不变；仍提供原固定名下载资产。

| 组件 | 版本 | 下载文件 |
|---|---|---|
| 中央服务器 | 2027.0.2 | Chrison-Blog-Helper-Server-2027.0.2.zip |
| Typecho | 2027.0.2（不变） | BlogHelper-Typecho-2027.0.2.zip / BlogHelper-Typecho.zip |
| WordPress | 2027.0.1（不变） | BlogHelper-WordPress-2027.0.1.zip / BlogHelper-WordPress.zip |
| 其他接入 | 协议不变 | BlogHelper-Other-API-Docs.zip |

## 中央后台更新

- 仪表盘按发送中、发送前阻止、结果不确定细分待核对任务，支持跳转筛选。
- 运动、心情、说说、推送任务及业务日志的状态显示中文解释，未知值保留。
- 用户与博客按已绑定、未完成绑定、仅登录用户三类统计，配置表与会话表用户按 OpenID 去重；仅登录含仍保留的过期会话。
- 创建时间及最近推送时间可降序排列，先全局排序再分页；排序与分类在翻页和管理操作后保留。
- 不变更数据库 schema、小程序接口、授权密令、V1/V2 协议或博客插件。旧插件仍由中央自动协商 V1，新插件仍强制 V2。

## 升级说明

已经运行中央 2027.0.1 的自建站点可备份后仅更新 core.php、admin/index.php、admin/style.css 三个文件，验证三路由 health 返回 2027.0.2 及后台和敏感路径保护。无新增数据库迁移要求，不覆盖配置和图片；此前已安装全部后台补丁者无需为功能重复更新，更新版本标记也应按备份流程进行。其他旧版本请先遵循完整年度重构升级说明。两个插件不需要重新安装，原微信小程序不需要更新。

## 验收

三个后台优化补丁已分别在 PHP 8.4.29 / MySQL 5.7.40 / Nginx 1.30.6 隔离环境测试，最终回归 154 条 PASS；维护者确认正式后台验收通过。2027.0.2 合并已验收的后台代码及中央版本标记，发行工作流重新执行兼容与安全测试，校验所有归档内容及下载后的 SHA256SUMS 后发布。不代表所有未验证环境均兼容。

- [安装、升级与回滚](https://github.com/ChrisonLeon/Chrison-Blog-Helper/blob/v2027.0.2/docs/DEPLOYMENT.md)
- [兼容性及测试范围](https://github.com/ChrisonLeon/Chrison-Blog-Helper/blob/v2027.0.2/docs/PUBLIC-COMPATIBILITY.md)
- [接口和协议](https://github.com/ChrisonLeon/Chrison-Blog-Helper/blob/v2027.0.2/docs/API.md)
