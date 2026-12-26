<?php
// Atomic reservation before writing posts. A crash leaves a permanent pending receipt;
// automatic recovery never repeats a possibly completed publication.
function bh_receipt_begin($body,$secret)
{
    global $bhDb,$bhPdo,$bhPrefix,$bhDal,$bhReceipt;
    $key=CbhProtocol::receiptKey($body);$finger=CbhProtocol::fingerprint($body);
    $v2=($body['protocol']??1)===2;
    $bhReceipt=array('key'=>$key,'secret'=>$secret,'v2'=>$v2,'id'=>$body['requestId']??'','claimed'=>false);
    if(!preg_match('/^[A-Za-z0-9_]+$/D',$bhPrefix))bh_reply(500,'数据表配置不合法');
    // Ping is authenticated but read-only; no durable reservation required.
    if($body['action']==='ping')return;
    try{
        $mysql=!isset($bhDb)||stripos((string)$bhDb->getAdapterName(),'mysql')!==false;
        $sqlite=isset($bhDb)&&stripos((string)$bhDb->getAdapterName(),'sqlite')!==false;
        if(!$mysql&&!$sqlite)bh_reply(500,'暂未验证此数据库适配器');
        $table=$bhPrefix.'blog_helper_receipt';
        $sql="CREATE TABLE IF NOT EXISTS ".$table." (request_key VARCHAR(64) PRIMARY KEY, fingerprint VARCHAR(64) NOT NULL, response TEXT NULL, created VARCHAR(25) NOT NULL)";
        if($mysql)$sql.=' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        if(isset($bhDb))$bhDb->query($sql);else $bhPdo->exec($sql);
        try{
            $bhDal['insert']('blog_helper_receipt',array('request_key'=>$key,'fingerprint'=>$finger,'created'=>date('c')));
            $bhReceipt['claimed']=true;
        }catch(Throwable $e){
            $old=$bhDal['selectOne']('blog_helper_receipt',array('fingerprint','response'),array('request_key'=>$key));
            if(!$old||!hash_equals($old['fingerprint'],$finger))bh_reply(403,'重复请求或请求内容不一致');
            $resp=json_decode((string)$old['response'],true);
            if(!$resp)bh_reply(409,'请求已接收，结果待核对');
            bh_reply($resp['code'],$resp['msg'],$resp['data']??null);
        }
    }catch(Throwable $e){bh_reply(500,'请求记录不可用，禁止写入');}
}
function bh_receipt_complete($resp)
{
    global $bhReceipt,$bhDal;
    if(!$bhReceipt)return $resp;
    if($bhReceipt['claimed']){
        try{$bhDal['insert']('blog_helper_log',array('openid'=>'','action'=>'push','request_data'=>'{}','result'=>$resp['code']===0?1:0,'created'=>date('Y-m-d H:i:s')));}catch(Throwable $e){}
        try{$bhDal['update']('blog_helper_receipt',array('response'=>json_encode($resp,JSON_UNESCAPED_UNICODE)),array('request_key'=>$bhReceipt['key']));}
        catch(Throwable $e){return array('code'=>500,'msg'=>'请求结果待核对');}
    }
    if($bhReceipt['v2'])$resp['receipt']=hash_hmac('sha256',$bhReceipt['id'].':'.CbhProtocol::json(['code'=>$resp['code'],'msg'=>$resp['msg'],'data'=>$resp['data']??null]),$bhReceipt['secret']);
    return $resp;
}
