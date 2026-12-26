# 中央服务端 2027

完整安装、旧库迁移、安全配置和回滚参见 [部署文档](../docs/DEPLOYMENT.md)。
中央部署目录为本目录，保留 /index.php?r=api/xxx、/?r=api/xxx、/api/xxx；后台 /admin/。
安装改为 CLI：复制 cbh-config.example.php 后执行 php bin/migrate.php，再执行 php bin/create-admin.php 用户名，通过 stdin 输入密码。
旧数据表/登录会话/配置/图片不重置；新数据库表为增量增加。API 参见 [接口文档](../docs/API.md)。
生产务必使用 HTTPS，并禁止访问 src、bin、storage、deploy、配置文件及上传目录的脚本。未完成实际测试前不要部署。
