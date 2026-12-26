# Chrison Blog Helper 2027 正式版

2027 年度重构发行批次：中央服务器 2027.0.1、Typecho 2027.0.2、WordPress 2027.0.1。

## 下载

| 组件 | 版本 | 安装包 |
|---|---|---|
| 中央服务器（自建服务） | 2027.0.1 | Chrison-Blog-Helper-Server-2027.0.1.zip |
| Typecho 插件 | 2027.0.2 | BlogHelper-Typecho-2027.0.2.zip |
| WordPress 插件 | 2027.0.1 | BlogHelper-WordPress-2027.0.1.zip |
| 其他博客接入 | V1 兼容 / V2 新接入 | BlogHelper-Other-API-Docs.zip |

旧固定下载文件名 BlogHelper-Typecho.zip、BlogHelper-WordPress.zip 继续提供，分别与对应版本安装包完全相同。SHA256SUMS 覆盖所有六份 ZIP。

## 升级顺序：中央先升级，博客插件分批升级

- 使用已升级的托管中央服务，直接升级对应博客插件即可；自建中央必须先升级中央服务器。原微信小程序无须更新。
- 旧插件仍可使用 V1；中央自动协商、验证 V2 回执并保存 V2 能力，不允许已验证绑定降级。
- 新版两个插件所有 POST（含 ping）强制 V2，不再提供 V1/V2 开关。既有 WordPress REST 路径中的 v1 不代表消息协议版本。
- 保留原授权密令、配置、历史记录、图片、前端 API 与短代码；升级前备份，不要卸载后重装或删除表。

## 主要改进

中央服务模块化、管理后台与图片预览、同步任务及安全重试、增量迁移、SSRF 防御、限流、日志脱敏、V2 HMAC 签名和幂等收据；Typecho 配置生命周期修复、WordPress REST/媒体/分类及标签改进。保留运动、心情、说说、灯箱和模板调用。

## 验收与文档

最终 22 组隔离测试及三个组件各九项正式业务验收均由维护者确认通过。本次公开发行保留已验收的运行代码与资源，文档及配置示例采用通用内容；不承诺未验证的所有 CMS/PHP/主题和多节点容量组合。

- [安装、升级、迁移及回滚](https://github.com/ChrisonLeon/Chrison-Blog-Helper/blob/v2027.0.1/docs/DEPLOYMENT.md)
- [兼容性测试范围](https://github.com/ChrisonLeon/Chrison-Blog-Helper/blob/v2027.0.1/docs/PUBLIC-COMPATIBILITY.md)
- [接口与 V2 协议](https://github.com/ChrisonLeon/Chrison-Blog-Helper/blob/v2027.0.1/docs/API.md)
- [其他博客接入](https://github.com/ChrisonLeon/Chrison-Blog-Helper/blob/v2027.0.1/blog-connectors/other/README.md)
