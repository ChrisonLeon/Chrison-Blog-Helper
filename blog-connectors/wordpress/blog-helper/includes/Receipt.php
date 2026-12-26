<?php
if(!defined('ABSPATH'))exit;
function blog_helper_receipt_begin($body,$secret){
    global $wpdb,$blogHelperReceipt;
    $key=CbhProtocol::receiptKey($body);$finger=CbhProtocol::fingerprint($body);
    $blogHelperReceipt=['key'=>$key,'secret'=>$secret,'id'=>$body['requestId']??'','v2'=>($body['protocol']??1)===2,'claimed'=>false];
    if($body['action']==='ping')return null;
    $table=$wpdb->prefix.'blog_helper_receipt';
    $oldSuppress=$wpdb->suppress_errors(true);
    try{
        $ok=$wpdb->insert($table,['request_key'=>$key,'fingerprint'=>$finger,'created'=>current_time('mysql')]);
        if($ok===1){$blogHelperReceipt['claimed']=true;return null;}
        $old=$wpdb->get_row($wpdb->prepare("SELECT fingerprint,response FROM $table WHERE request_key=%s",$key),ARRAY_A);
        if(!$old)return blog_helper_reply(500,'请求记录不可用，禁止写入');
        if(!hash_equals($old['fingerprint'],$finger))return blog_helper_reply(403,'重复请求内容不一致');
        $resp=json_decode((string)$old['response'],true);
        if(!$resp)return blog_helper_reply(409,'请求已接收，结果待核对');
        return blog_helper_reply($resp['code'],$resp['msg'],$resp['data']??null);
    }finally{$wpdb->suppress_errors($oldSuppress);}
}
function blog_helper_receipt_complete($resp){
    global $wpdb,$blogHelperReceipt;
    if(!$blogHelperReceipt)return $resp;
    $context=$blogHelperReceipt;$blogHelperReceipt=null;
    if($context['claimed']){
        $ok=$wpdb->update($wpdb->prefix.'blog_helper_receipt',['response'=>wp_json_encode($resp)],['request_key'=>$context['key']]);
        if($ok===false)return ['code'=>500,'msg'=>'请求结果待核对'];
    }
    if($context['v2'])$resp['receipt']=hash_hmac('sha256',$context['id'].':'.CbhProtocol::json(['code'=>$resp['code'],'msg'=>$resp['msg'],'data'=>$resp['data']??null]),$context['secret']);
    return $resp;
}
