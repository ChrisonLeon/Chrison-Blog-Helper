<?php
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', '0');
require __DIR__ . '/core.php';
require __DIR__ . '/src/Router.php';
require __DIR__ . '/src/System.php';
require __DIR__ . '/src/Auth.php';
require __DIR__ . '/src/Steps.php';
require __DIR__ . '/src/Status.php';
require __DIR__ . '/src/Talk.php';
require __DIR__ . '/src/ConfigApi.php';

try {
    $route=cbh_route();
    $routes=[
        'health' => 'cbh_api_health',
        'login' => 'cbh_api_login',
        'steps/last' => 'cbh_api_steps_last',
        'steps/sync' => 'cbh_api_steps_sync',
        'steps/push' => 'cbh_api_steps_push',
        'status/push' => 'cbh_api_status_push',
        'talk/upload' => 'cbh_api_talk_upload',
        'talk/push' => 'cbh_api_talk_push',
        'config/get' => 'cbh_api_config_get',
        'config/save' => 'cbh_api_config_save',
        'config/test' => 'cbh_api_config_test',

    ];
    if(!isset($routes[$route])) cbh_fail(4000,'未知接口：'.$route);
    cbh_write_log('info','request',['route'=>$route,'method'=>$_SERVER['REQUEST_METHOD']??'-']);
    if($route!=='health') cbh_guard_request($route);
    $routes[$route]();
} catch (Throwable $e) {
    cbh_write_log('error','exception',['route'=>cbh_route(),'type'=>get_class($e)]);
    cbh_fail(5000,'服务器异常，请稍后重试');
}
