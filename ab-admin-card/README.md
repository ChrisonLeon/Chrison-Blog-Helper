# Blog Helper × AdminBeautify 概要页卡片(微信步数 / 心情状态)

为 Typecho 后台美化插件 **AB Admin(AdminBeautify)** 的「自定义卡片」功能编写的卡片,在后台概要页展示小程序推送的 **微信步数、步数日期、心情状态**(含插件内置心情图标)。

- 数据读取自 **博客本地数据表**(`blog_helper_wechat` / `blog_helper_status`,即 push.php 收到的数据),用 AB Admin 提供的 `ab.db.read` 只读取数
- **不修改任何现有代码**——卡片以「图标 + 标题 + HTML + JS」形式粘贴进 AB Admin 设置即可
- 数据缓存 60 秒(全站共享),每 5 分钟自动刷新,也可点「刷新」按钮立即查库

## 前提条件

1. BlogHelper 插件已启用,且已收到过小程序推送(两张表有数据)
2. AB Admin 已启用,并开启了「概要页卡片设置 → 自定义卡片」;版本需支持 `ab.db.read` 只读查库

## 安装步骤

控制台 → 插件 → AdminBeautify 设置 →「概要页卡片设置」→ 开启「自定义卡片」→「添加卡片」,按下表填写:

| 配置项 | 填写内容 |
| --- | --- |
| 图标 | `directions_walk`(Material Icons 名称) |
| 标题 | `微信步数` |
| HTML | 留空 |
| JS | 粘贴 [card.js](card.js) 的**全部内容** |

保存后回到概要页即可看到卡片。JS 会被 AB Admin 转存到数据库,之后修改代码需重新粘贴保存。

## 卡片行为

- **微信步数**:hero 大数字磁贴,副标题显示同步时间(M月D日 HH:MM)
- **步数日期**:行列表展示 `step_date`(YYYY-MM-DD),标签中附相对天数(如「步数日期 · 今天 / 昨天 / 3 天前」;AB Admin 的 row 组件不渲染 hint 字段)
- **心情状态**:深色圆角底显示内置白色线稿 PNG(按 `emoji_id` 最后一段映射 `assets/status/{code}.png`,与插件 `Api::iconCode` 规则一致),旁边为心情名称 + 自定义文字;无图标代码时显示 emoji 字符,图片加载失败自动退回
- **底部入口**:跳转 BlogHelper 插件设置页
- 无数据时显示空状态;查询失败显示错误提示条(请确认插件已启用且数据表存在)

## 需要你确认 / 已知限制

1. **后台目录**:底部入口链接按默认后台路径 `/admin/options-plugin.php?config=BlogHelper` 拼接;若你修改过后台目录,请改 card.js 顶部的 `SETTINGS_URL`。
2. **ab.db 表名**:传给 `ab.db.read` 的表名不带站点前缀,由 AB Admin 自动补;若保存后卡片提示表不允许读取 `blog_helper_*`,说明你的 AB Admin 版本对可读表有白名单,需升级 AB Admin。
3. **多用户推送**:卡片显示「全站最新一条」(与主题调用 `Api::latestSteps()` 默认行为一致)。若有多个小程序用户向你的博客推送、只想看自己的数据,把 card.js 中两处 `ab.db.read` 的查询参数加上 `where: [{ field: 'openid', op: '=', value: '你的openid' }]`。
4. 心情 PNG 是白色线稿,卡片内已固定放在深色圆角底色块(`#4A5568`)中显示,与插件设置页的推荐用法一致。

## 数据来源(字段对照)

| 表 | 字段 | 用途 |
| --- | --- | --- |
| `{前缀}blog_helper_wechat` | `steps` / `step_date` / `created` | 步数 / 步数日期 / 同步时间 |
| `{前缀}blog_helper_status` | `emoji_id` / `emoji_name` / `emoji` / `custom_text` / `created` | 图标ID / 心情名称 / emoji字符 / 自定义文字 / 同步时间 |
