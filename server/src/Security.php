<?php
function cbh_guard_request($route) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') cbh_fail(4001,'请使用 POST 请求');
    $max = $route==='talk/upload' ? 12*1024*1024 : 256*1024;
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>$max) cbh_fail(4001,'请求体过大');
    $limit = $route==='login' ? 30 : 180;
    cbh_rate_limit('ip:'.$route.':'.cbh_client_ip(), $limit);
    $token=cbh_param('token');
    if ($token!=='') cbh_rate_limit('token:'.$route.':'.hash('sha256',$token),$route==='talk/upload'?30:120);
}
function cbh_rate_limit($key,$limit) {
    $bucket=(int)floor(time()/60); $key=hash('sha256',$key);
    cbh_query('INSERT INTO '.cbh_table('rate_limit').' (scope,bucket,hits) VALUES (?,?,1) ON DUPLICATE KEY UPDATE hits=hits+1',[$key,$bucket]);
    $row=cbh_fetch('SELECT hits FROM '.cbh_table('rate_limit').' WHERE scope=? AND bucket=?',[$key,$bucket]);
    if((int)$row['hits']>$limit)cbh_fail(429,'请求过于频繁，请稍后重试');
    if(random_int(1,300)===1)cbh_query('DELETE FROM '.cbh_table('rate_limit').' WHERE bucket<?',[$bucket-10]);
}
function cbh_public_url($url) {
    return CbhSafeHttp::target($url,cbh_cfg('security.allow_http',false)===true,(array)cbh_cfg('security.allowed_public_ports',[]))!==null;
}
function cbh_safe_url_for_log($url) {
    $p=parse_url((string)$url);
    return is_array($p)&&isset($p['host']) ? ($p['scheme']??'https').'://'.$p['host'] : '';
}
function cbh_safe_message($message) {
    // External error strings can contain secrets/URLs; never persist them in new logs.
    return preg_replace('/[\r\n\t]/',' ',mb_substr((string)$message,0,255));
}

// Optional future mini-program requestId: legacy clients omit it and keep old semantics.
// Do not guess idempotency by content; two intentionally identical posts are legitimate.
function cbh_request_claim($openid){
    global $cbhRequestClaim;
    $route=cbh_route();
    if(!in_array($route,['steps/push','status/push','talk/push'],true))return;
    $body=cbh_input();
    if(!array_key_exists('requestId',$body))return;
    $id=$body['requestId'];
    if(!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{16,80}$/D',$id))cbh_fail(4001,'requestId 格式异常');
    $key=hash('sha256',$openid."\0".$route."\0".$id);
    unset($body['token']);
    $finger=hash('sha256',CbhProtocol::json($body));
    $claim=cbh_query('INSERT IGNORE INTO '.cbh_table('request_receipt').' (request_key,fingerprint,created_at) VALUES (?,?,NOW())',[$key,$finger]);
    if($claim->rowCount()===1){$cbhRequestClaim=$key;return;}
    $row=cbh_fetch('SELECT fingerprint,response FROM '.cbh_table('request_receipt').' WHERE request_key=?',[$key]);
    if(!$row||!hash_equals($row['fingerprint'],$finger))cbh_fail(409,'requestId 对应请求内容不同');
    $resp=json_decode((string)$row['response'],true);
    if(!$resp)cbh_fail(409,'请求已接收，结果待核对');
    cbh_respond($resp['code'],$resp['msg'],$resp['data']??null);
}
function cbh_request_complete($resp){
    global $cbhRequestClaim;
    if(!$cbhRequestClaim)return $resp;
    $key=$cbhRequestClaim;$cbhRequestClaim=null;
    try{cbh_query('UPDATE '.cbh_table('request_receipt').' SET response=? WHERE request_key=?',[json_encode($resp,JSON_UNESCAPED_UNICODE),$key]);}
    catch(Throwable $e){cbh_write_log('error','receipt_write',['type'=>get_class($e)]);}
    return $resp;
}

function cbh_check_user_control($openid){
    $row=cbh_fetch('SELECT suspended FROM '.cbh_table('user_control').' WHERE openid=?',[$openid]);
    if($row&&!empty($row['suspended']))cbh_fail(403,'账户已暂停服务，请联系管理员');
}
