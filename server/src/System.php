<?php
function cbh_api_health() {
    $info = [
        'cbh_version' => CBH_VERSION,
        'server_time' => date('Y-m-d H:i:s'),
    ];

    cbh_ok($info);
}
