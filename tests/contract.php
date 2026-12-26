<?php
$root=dirname(__DIR__);
$shared=is_dir($root.'/shared')?$root.'/shared':'/opt/cbh-shared';
require $shared.'/Protocol.php';
require $shared.'/SafeHttp.php';
function check($ok,$name){if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "PASS: $name\n";}
$secret='fixture-secret-32-characters-long';
$body=['action'=>'storys','openid'=>'test_openid_001','timestamp'=>'1720000000','nonce'=>'1234567890abcdef','title'=>'测试','content'=>'正文','images'=>['https://example.org/a.png'],'location'=>['latitude'=>31.23,'longitude'=>121.47]];
$legacy=CbhProtocol::legacy('storys',$body['openid'],$body['timestamp'],$body['nonce'],$body['title'],$secret);
check($legacy===hash('sha256','storys'.$body['openid'].$body['timestamp'].$body['nonce'].'测试'.$secret),'legacy signature');
$body['protocol']=2;$body['requestId']=str_repeat('a',32);$body['sign2']=CbhProtocol::signature($body,$secret);$body['sign']=$body['sign2'];
check(CbhProtocol::validV2($body,$secret),'valid V2 signature');
check($body['sign']!==$legacy,'V2 cannot be accepted as V1');
$key=CbhProtocol::receiptKey($body);$fp=CbhProtocol::fingerprint($body);
$changed=$body;$changed['content']='篡改';check(!CbhProtocol::validV2($changed,$secret),'body tampering rejected');
$changed=$body;$changed['images'][]='https://example.org/b.png';check(!CbhProtocol::validV2($changed,$secret),'image tampering rejected');
$changed=$body;$changed['nonce']='abcdef1234567890';$changed['timestamp']='1720000010';$changed['sign2']=CbhProtocol::signature($changed,$secret);$changed['sign']=$changed['sign2'];
check(CbhProtocol::validV2($changed,$secret)&&CbhProtocol::receiptKey($changed)===$key&&CbhProtocol::fingerprint($changed)===$fp,'stable receipt on retry');
foreach(['127.0.0.1','10.1.2.3','169.254.169.254','172.16.1.1','192.168.0.1','100.64.0.1','198.18.1.1','224.0.0.1','::1','0.0.0.0'] as $ip)check(!CbhSafeHttp::publicIp($ip),'block '.$ip);
foreach(['file:///etc/passwd','http://127.0.0.1','https://169.254.169.254','https://user@example.org','https://8.8.8.8:444','https://[::1]','https://2130706433','https://127.1'] as $url)check(CbhSafeHttp::target($url,true)===null,'block unsafe URL '.$url);
check(CbhSafeHttp::publicIp('8.8.8.8'),'public IPv4');
check(CbhSafeHttp::imageType('<html>not an image</html>')===null,'reject fake image');
