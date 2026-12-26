<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/core.php';
$username=$argv[1]??'';
if(!preg_match('/^[A-Za-z0-9_.-]{3,80}$/D',$username)){fwrite(STDERR,"Usage: php bin/create-admin.php username < password-file\n");exit(1);}
$password=rtrim((string)fgets(STDIN),"\r\n");
if(strlen($password)<12||strlen($password)>72){fwrite(STDERR,"Password must be 12-72 bytes\n");exit(1);}
try {
    cbh_query('INSERT INTO '.cbh_table('admin').' (username,password_hash,created_at) VALUES (?,?,NOW())',[$username,password_hash($password,PASSWORD_DEFAULT)]);
    echo "Administrator created.\n";
} catch(Throwable $e){fwrite(STDERR,"Creation failed (username exists or migration required).\n");exit(1);}
