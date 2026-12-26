<?php
// Compatibility bootstrap; implementation lives in src/.
define("CBH_VERSION", "2027.0.2");
require_once __DIR__ . '/src/SafeHttp.php';
require_once __DIR__ . '/src/Protocol.php';
require_once __DIR__ . '/src/Config.php';
require_once __DIR__ . '/src/Logging.php';
require_once __DIR__ . '/src/Images.php';
require_once __DIR__ . '/src/Request.php';
require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/Session.php';
require_once __DIR__ . '/src/Wechat.php';
require_once __DIR__ . '/src/BlogConfig.php';
require_once __DIR__ . '/src/Forward.php';
require_once __DIR__ . '/src/BusinessLog.php';
require_once __DIR__ . '/src/Security.php';
require_once __DIR__ . '/src/Tasks.php';
