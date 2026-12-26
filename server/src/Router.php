<?php
function cbh_route() {
    if (isset($_GET['r']) && is_string($_GET['r'])) {
        $route = (string)$_GET['r'];
    } else {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $base = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        if ($base !== '/' && $base !== '' && strpos($uri, $base . '/') === 0) {
            $uri = substr($uri, strlen($base));
        }
        $route = $uri;
    }
    // 防御性规范化：客户端拼接可能产生 // 或前导斜杠，这里统一清理
    $route = trim($route, "/ \t");
    $route = preg_replace('#^(?:index\.php/?)#', '', $route);
    $route = preg_replace('#^api/#', '', $route);
    return ltrim($route, '/');
}

