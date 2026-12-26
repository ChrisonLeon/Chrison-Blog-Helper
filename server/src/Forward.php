<?php
function cbh_build_sign($action,$openid,$timestamp,$nonce,$keyfield,$secret) {
    return CbhProtocol::legacy($action,$openid,$timestamp,$nonce,$keyfield,$secret);
}
function cbh_credential_hash($config) {
    return hash_hmac('sha256',(string)$config['api_url'],(string)$config['secret']);
}
// 0 = not identified; 1 = legacy confirmed; 2 = authenticated V2, never downgrade.
function cbh_protocol_for($openid,$config) {
    $row=cbh_fetch('SELECT protocol FROM '.cbh_table('blog_capability').' WHERE openid=? AND credential_hash=?',[$openid,cbh_credential_hash($config)]);
    return $row?(int)$row['protocol']:0;
}
function cbh_record_protocol($openid,$config,$protocol) {
    $hash=cbh_credential_hash($config);
    cbh_query('INSERT INTO '.cbh_table('blog_capability').' (openid,credential_hash,protocol,checked_at) VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE protocol=GREATEST(protocol,VALUES(protocol)),checked_at=NOW()',[$openid,$hash,$protocol]);
    // Keep the old V2 pin table for a compatible rollback to 2027.0.0.
    if($protocol===2)cbh_query('INSERT INTO '.cbh_table('blog_protocol').' (openid,credential_hash,enabled_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE credential_hash=VALUES(credential_hash),enabled_at=NOW()',[$openid,$hash]);
}
function cbh_claims_v2($data) {
    if(!is_array($data))return false;
    $protocols=$data['data']['protocols']??$data['protocols']??[];
    return array_key_exists('receipt',$data) || ($data['protocol']??null)===2 ||
        (is_array($protocols)&&(in_array(2,$protocols,true)||in_array('2',$protocols,true)));
}
function cbh_legacy_rejection($res) {
    // A transport failure, server error, redirect or unsigned success is NOT a legacy signal.
    $http=$res[4]??0;$err=$res[5]??'unknown';
    if($err!==''||(!($http>=200&&$http<300)&&!in_array($http,[400,401,403,404,405,422],true)))return false;
    $data=json_decode((string)$res[2],true);
    if(!is_array($data)||cbh_claims_v2($data)||!isset($data['code'])||!is_numeric($data['code']))return false;
    $code=(float)$data['code'];
    return in_array($code,[1.0,400.0,401.0,403.0,404.0,405.0,422.0,4001.0,4003.0,4004.0],true);
}
// Probe with signed, read-only ping; only a positive legacy ping after an explicit
// rejection permits V1. Recheck legacy every time so file-only plugin upgrades
// are recognized automatically without requiring config changes or administrator action.
function cbh_discover_protocol($openid,$config,$timeout=10,$ping=false) {
    $known=cbh_protocol_for($openid,$config);
    if($known===2){
        if(!$ping)return [2,null];
        return [2,cbh_send_blog($openid,$config,'ping','',[],$timeout,2)];
    }
    $t=min(5,$timeout);
    $v2=cbh_send_blog($openid,$config,'ping','',[],$t,2);
    if($v2[0]){
        cbh_record_protocol($openid,$config,2);
        return [2,$v2];
    }
    if(!cbh_legacy_rejection($v2))return [0,$v2];
    // Another request may already have pinned V2.
    if(cbh_protocol_for($openid,$config)===2)return cbh_discover_protocol($openid,$config,$timeout,$ping);
    $v1=cbh_send_blog($openid,$config,'ping','',[],$t,1);
    if(!$v1[0])return [0,$v1];
    if(cbh_claims_v2(json_decode((string)$v1[2],true)))return [0,[false,'插件声明支持 V2，但未通过签名验证',null,false]];
    cbh_record_protocol($openid,$config,1);
    if(cbh_protocol_for($openid,$config)===2)return cbh_discover_protocol($openid,$config,$timeout,$ping);
    return [1,$v1];
}
function cbh_send_blog($openid,$config,$action,$keyfield,$extra,$timeout,$protocol=1,$requestId=null) {
    if($protocol===1&&cbh_protocol_for($openid,$config)===2)return [false,'绑定已验证 V2，禁止 V1 发送',null,false,0,'protocol_pinned'];
    $ts=(string)time();$nonce=bin2hex(random_bytes(16));
    $payload=array_merge(['action'=>$action,'openid'=>$openid,'timestamp'=>$ts,'nonce'=>$nonce],$extra);
    $payload['sign']=cbh_build_sign($action,$openid,$ts,$nonce,$keyfield,$config['secret']);
    if($protocol===2){
        $payload['protocol']=2;$payload['requestId']=$requestId??bin2hex(random_bytes(16));
        $payload['sign2']=CbhProtocol::signature($payload,$config['secret']);
        $payload['sign']=$payload['sign2'];
    }
    $start=microtime(true);
    list($raw,$http,$err,$sent)=CbhSafeHttp::request($config['api_url'],json_encode($payload,JSON_UNESCAPED_UNICODE),$timeout,1024*1024,cbh_cfg('security.allow_http',false)===true,(array)cbh_cfg('security.allowed_public_ports',[]));
    $data=json_decode((string)$raw,true);$code=is_array($data)?($data['code']??-1):-1;
    $ok=$http>=200&&$http<300&&is_numeric($code)&&(float)$code===0.0;
    // V2 success requires a signed receipt from a V2-capable plugin; never silently downgrade.
    if($ok&&$protocol===2){
        $receipt=$data['receipt']??'';
        $expected=hash_hmac('sha256',$payload['requestId'].':'.CbhProtocol::json(['code'=>$data['code'],'msg'=>$data['msg']??'','data'=>$data['data']??null]),$config['secret']);
        $ok=is_string($receipt)&&hash_equals($expected,$receipt);
    }
    $msg=$ok?(string)($data['msg']??'ok'):(!is_array($data)?'博客接口响应异常（非JSON）':($data['msg']??$data['message']??'博客端返回未知错误'));
    if(!is_string($msg))$msg='博客端返回未知错误';
    if(!$sent)$msg='博客接口地址不允许访问或网络组件不可用';
    elseif($protocol===2 && !$ok && is_numeric($code) && (float)$code===0.0)$msg='V2 回执校验失败，禁止自动降级';
    cbh_write_log('info','forward_result',['action'=>$action,'http'=>$http,'ok'=>$ok,'duration_ms'=>(int)((microtime(true)-$start)*1000)]);
    return [$ok,$msg,$raw,$sent,$http,$err];
}
function cbh_forward_to_blog($openid,$config,$action,$keyfield,$extra,$timeout=10,$businessId=0) {
    if($action==='ping'){list($protocol,$result)=cbh_discover_protocol($openid,$config,$timeout,true);return $result;}
    return cbh_task_create_and_send($openid,$config,$action,$keyfield,$extra,$timeout,$businessId);
}
