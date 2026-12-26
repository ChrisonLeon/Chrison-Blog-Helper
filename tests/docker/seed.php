<?php
// Runs only inside the disposable test image.
if(PHP_SAPI!=='cli')exit(1);
require '/var/www/html/core.php';
if(cbh_cfg('db.name')!=='cbh_test'||cbh_cfg('db.host')!=='db')exit(2);
$openid='fixture_openid_2027';$token=str_repeat('b',64);$key=random_bytes(16);$iv=random_bytes(16);
cbh_query('DELETE FROM '.cbh_table('user_control').' WHERE openid=?',[$openid]);
cbh_query('DELETE FROM '.cbh_table('user_config').' WHERE openid=?',[$openid]);
cbh_query('INSERT INTO '.cbh_table('session').' (token,openid,session_key,created_at,expires_at) VALUES (?,?,?,NOW(),DATE_ADD(NOW(),INTERVAL 1 DAY)) ON DUPLICATE KEY UPDATE token=VALUES(token), session_key=VALUES(session_key), expires_at=VALUES(expires_at)',[$token,$openid,base64_encode($key)]);
$data=json_encode(['stepInfoList'=>[['step'=>12345,'timestamp'=>time()]],'watermark'=>['appid'=>cbh_cfg('wx.appid')]]);
$enc=openssl_encrypt($data,'AES-128-CBC',$key,OPENSSL_RAW_DATA,$iv);
echo json_encode(['token'=>$token,'encryptedData'=>base64_encode($enc),'iv'=>base64_encode($iv)]);
