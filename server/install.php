<?php
// Web installation is disabled to prevent unauthenticated setup/credential exposure.
http_response_code(403);
header('Content-Type: text/plain; charset=utf-8');
echo '请使用服务器 CLI：php bin/migrate.php（先创建 cbh-config.php）';
