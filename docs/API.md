# 接口兼容与协议

## 小程序 V1 中央服务
三种入口等价：/index.php?r=api/xxx、/?r=api/xxx、/api/xxx。最后一种需要 Web 服务器重写。业务接口 POST JSON（上传 multipart）；原有表单提交也保留。成功 HTTP 200 JSON {"code":0,"msg":"ok","data":{...}}，业务错误仍为 HTTP 200 JSON code 非 0，通常无 data。不得把 forwarded=true 理解成入队成功。

| 路由 | 参数（除 login/health 外 token 必填） | 成功 data |
|---|---|---|
| health | 无，GET/POST | cbh_version, server_time |
| login | code | token, openid |
| steps/last | token | lastPushTime |
| steps/sync | encryptedData, iv | steps, stepDate, lastPushTime |
| steps/push | encryptedData, iv | steps, stepDate, pushTime, forwarded, forwardMsg |
| status/push | emojiId, emojiName, emoji, customText | pushTime, forwarded, forwardMsg |
| talk/upload | multipart file, token | url |
| talk/push | title, content, tags, images, imagePosition, imageLayout, location | pushTime, forwarded, forwardMsg |
| config/get | token | openid, blogType, siteUrl, apiUrl, secret |
| config/save | blogType, siteUrl, apiUrl, secret | saved |
| config/test | token | pong |

- 401 缺少/失效登录凭证；402 微信 session_key 解密失败；4000 未知接口；4001 参数异常；4002 微信登录失败或运动数据为空；4003 未配置博客无法测试；4004 尚未配置；5000 服务异常；5003 连通失败。
- 新增 403 暂停用户、429 限流、409 可选请求ID冲突/待核对。旧客户端仍按非零 code 处理。健康接口不公开 AppID、日志路径、PHP 详细环境。
- 运动同步不入库；步数推送入库之后同步转发、更新 lastPushTime。心情、说说仍可无配置入库，forwarded=false。
- 上传接受 JPEG/PNG/WebP/GIF，单张≤10MB，并限制像素；说说最多 9 张、10 个标签、正文 1000 字，图片必须指向自己的中央服务资源。新上传建立所有权；历史无所有权记录的既有公开资源仍可引用。
- 新版可选 requestId（16–80 位字母数字/下划线/连字符）用于三类推送，客户端应生成一次并在网络重试中保持相同 ID 与业务数据；旧小程序不发送此字段，不能判断两次完全相同的心情/说说究竟是重试还是有意发布，故不能无条件内容去重。
- 原状态/错误提示保留兼容语义，但安全异常、数据库异常及外部响应存在脱敏/通用化；严格校验不再接受旧版危险/格式错误输入。

## 博客端 V1
原博客接口地址不变：
- Typecho：/usr/plugins/BlogHelper/push.php
- WordPress：/wp-json/blog-helper/v1/push 或 /index.php?rest_route=/blog-helper/v1/push
- 自定义站点：其原配置 URL。

POST JSON action,openid,timestamp,nonce,sign + 业务字段；timestamp 为 Unix 秒字符串，允许偏差 300 秒。原签名：

    sign = lowercase_hex(SHA256(action + openid + timestamp + nonce + keyfield + secret))

keyfield：ping 空串；steps 为整数十进制字符串；status 为 emojiId 原始字符串；storys 为 title 原始字符串。
字段：steps → steps；status → emojiId,emojiName,emoji,customText；storys → title,content,tags,images,imagePosition,imageLayout,location。
成功 {"code":0,"msg":"..."}，发布返回 data.cid (Typecho) 或 data.post_id (WordPress)。
V1 仅保留给仍未更新的旧插件与第三方旧接入。2027.0.2 Typecho / 2027.0.1 WordPress 拒绝所有 V1 POST（包括 ping），返回 code=403。旧插件的幂等能力依实际实现而定；V1 不覆盖完整请求内容。

## 博客端 V2
保留原 URL；增加 protocol:2（整数）、requestId（32 位小写十六进制），每次推送业务 ID 固定、重试 timestamp/nonce 更新。
计算：
1. 移除 sign、sign2；对象键递归按字节字典序排列，数组保持顺序。
2. JSON 无多余空白，UTF-8、Unicode/斜杠不转义。数值必须与 PHP json_encode 表达一致，避免指数/浮点精度歧义。
3. sign2 = lowercase_hex(HMAC_SHA256(secret, canonical_json))，sign = sign2。**V2 不附带有效 V1 签名**，即使协议字段遭删除也不能通过旧插件校验。
4. 成功响应额外 receipt = HMAC_SHA256(secret, requestId + ":" + canonical_json({code,msg,data}))，无 data 时固定 null。
5. 新版插件幂等键为 openid + 版本 + requestId；旧版收据机制可能使用 V1 nonce；持久化业务指纹忽略 timestamp、nonce、sign、sign2；相同 ID 不同内容拒绝。先占位后写业务，有结果返回原响应；崩溃/待确认占位不重复执行。

中央 2027.0.1 及后续维护版自动协商：未识别或已确认 V1 的绑定，业务发送前/小程序连通测试先发送只读 V2 ping 并验证成功回执。仅当取得明确的旧协议拒绝响应、无 V2 能力声明且再次发出的 V1 签名 ping 明确成功时，才向旧插件发送 V1 业务。DNS/连接失败、超时、重定向、服务端错误、非 JSON、无效 V2 成功回执或对方声明 V2 均禁止降级。对旧接入程序，应正常返回签名错误码（推荐 403）并支持合法 V1 ping，不能把不可信的无签名成功作为兼容证据。
成功验证 V2 后，以用户 ID + API URL/密钥指纹保存永久 V2 能力；后续业务直接走 V2，不接受降级。新密钥/URL 是新绑定，需要重新探测；恢复旧绑定会重新使用旧绑定的已验证 V2 能力。原 V2 启用记录和已验证的成功任务增量迁移。中央后台仅展示协议和「重新探测」，不提供人工切换。V1 旧插件每次增加最多两个只读探测，V2 已确认绑定无额外探测（重试或连通测试除外）。旧接口路径的 `v1` 是 REST 路由命名，不等于消息协议版本。

## 任务状态及失败处理
- sending：已占位尝试发送；异常退出超过 5 分钟可标记待核对，不直接重发。
- blocked：协议协商或出站前校验失败，业务请求未发送；允许相同配置重试。protocol 0 表示未完成协商，attempts 仅计业务发送尝试。
- uncertain：请求可能送达但没有成功回执；V1 禁止重发。V2 必须再次成功签名探测且使用同一个 requestId，插件重复返回原结果。
- success：确认博客响应成功；V2 回执签名必须匹配。
- 未配置博客只记录业务表，不向外转发，不擅自绑定/重放历史记录。

对旧插件/自定义接口，中央不会自动降级 V2 写入或重试不确定 V1。因分布式网络、插件崩溃存在结果不确定窗口，本设计优先保证避免重复发文，不保证每个失败任务一定能够成功补发。
