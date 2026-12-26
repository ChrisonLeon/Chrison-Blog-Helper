<?php
// Disposable local test environment only. Never deploy this fixture.
$fixturePrefix=getenv('CBH_MIGRATION_FIXTURE_PREFIX');
if($fixturePrefix!==false&&!preg_match('/^cbh_mig_[a-f0-9]{12}_$/D',$fixturePrefix))throw new RuntimeException('Unexpected migration fixture prefix');
$fixturePort=getenv('CBH_TEST_HTTP_PORT')?:'18080';
if(!preg_match('/^(?:1808[012]|181[0-9]{2})$/D',$fixturePort))throw new RuntimeException('Unexpected isolated central test port');
$fixtureHost='db';
if(getenv('CBH_DB_CHAIN_FIXTURE')==='1'){
    $fixtureHost=getenv('CBH_DB_CHAIN_TARGET')?:'db84';
    if($fixtureHost!=='db84')throw new RuntimeException('Unexpected chain migration target');
}
return [
 'db'=>['host'=>$fixtureHost,'port'=>3306,'name'=>'cbh_test','user'=>'cbh_test','pass'=>'isolated-test-password','prefix'=>$fixturePrefix?:'cbh_','charset'=>'utf8mb4'],
 'wx'=>['appid'=>'wx_test_fixture','appsecret'=>''],
 'public_base_url'=>'http://127.0.0.1:'.$fixturePort,
 'security'=>['allow_http'=>true],
 'admin'=>['secure_cookie'=>false],
 'log'=>['enabled'=>true,'level'=>'info','days'=>2],
];
