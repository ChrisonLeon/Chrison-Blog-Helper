<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/core.php';
require dirname(__DIR__).'/src/Schema.php';
try {
    cbh_migrate();
    echo "Migration complete. Existing tables and records retained.\n";
} catch(Throwable $e) { fwrite(STDERR,"Migration failed: ".get_class($e)." (check DB permissions/schema)\n");exit(1); }
