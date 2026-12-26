<?php
function cbh_task_create_and_send($openid,$config,$action,$keyfield,$extra,$timeout,$businessId) {
    $protocol=0;
    $id=bin2hex(random_bytes(16));
    cbh_query('INSERT INTO '.cbh_table('push_task').' (request_id,openid,action,business_id,credential_hash,protocol,keyfield,payload,state,attempts,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,0,NOW(),NOW())',
        [$id,$openid,$action,$businessId,cbh_credential_hash($config),$protocol,$keyfield,json_encode($extra,JSON_UNESCAPED_UNICODE),'sending']);
    list($protocol,$probe)=cbh_discover_protocol($openid,$config,$timeout);
    if(!$protocol){
        $res=[false,$probe[1],null,false];
    }else{
        if(cbh_protocol_for($openid,$config)===2)$protocol=2;
        cbh_query('UPDATE '.cbh_table('push_task').' SET protocol=?,attempts=1,updated_at=NOW() WHERE request_id=?',[$protocol,$id]);
        $res=cbh_send_blog($openid,$config,$action,$keyfield,$extra,$timeout,$protocol,$id);
    }
    cbh_task_finish($id,$res);
    return $res;
}
function cbh_task_finish($id,$res) {
    $state=$res[0]?'success':($res[3]?'uncertain':'blocked');
    cbh_query('UPDATE '.cbh_table('push_task').' SET state=?,last_error=?,updated_at=NOW() WHERE request_id=?',
        [$state,$res[0]?'':($state==='blocked'?'发送前检查失败':'未获得已验证成功回执'),$id]);
}
function cbh_retry_task($id) {
    $task=cbh_fetch('SELECT * FROM '.cbh_table('push_task').' WHERE id=?',[$id]);
    if(!$task||!in_array($task['state'],['blocked','uncertain'],true))return '该任务不可重试';
    $control=cbh_fetch('SELECT suspended FROM '.cbh_table('user_control').' WHERE openid=?',[$task['openid']]);
    if(!empty($control['suspended']))return '用户已暂停服务';
    $config=cbh_get_user_config($task['openid']);
    if(!cbh_config_ready($config)||!hash_equals($task['credential_hash'],cbh_credential_hash($config)))return '配置已修改：禁止向新地址重试旧任务';
    // V1 only when it was never sent. V2 same request ID, fingerprint and endpoint.
    if((int)$task['protocol']!==2 && $task['state']!=='blocked')return 'V1 已发送结果不确定或协议未确定，请人工核对，不会重发';
    // Verify V2 at retry time with signed ping. Never resend to a downgraded plugin.
    $protocol=(int)$task['protocol'];
    if($protocol===2){
        $probe=cbh_send_blog($task['openid'],$config,'ping','',[],10,2);
        if(!$probe[0])return 'V2 安全探测失败，禁止重试';
        cbh_record_protocol($task['openid'],$config,2);
    }else{
        list($protocol,$probe)=cbh_discover_protocol($task['openid'],$config,10);
        if(!$protocol)return '协议探测失败，未发送业务';
        if(cbh_protocol_for($task['openid'],$config)===2)$protocol=2;
    }
    $claim=cbh_query('UPDATE '.cbh_table('push_task').' SET state=?,protocol=?,attempts=attempts+1,updated_at=NOW() WHERE id=? AND state=? AND attempts=?',
        ['sending',$protocol,$id,$task['state'],$task['attempts']]);
    if($claim->rowCount()!==1)return '任务已由其他管理员处理';
    $res=cbh_send_blog($task['openid'],$config,$task['action'],$task['keyfield'],json_decode($task['payload'],true),$task['action']==='storys'?60:10,$protocol,$task['request_id']);
    cbh_task_finish($task['request_id'],$res);
    $table=['steps'=>'steps','status'=>'status','storys'=>'talk'][$task['action']]??null;
    if($table&&$task['business_id'])cbh_query('UPDATE '.cbh_table($table).' SET forward_status=?,forward_msg=? WHERE id=? AND openid=?',
        [$res[0]?1:2,$res[0]?'': '重试未获得成功回执',$task['business_id'],$task['openid']]);
    return $res[0]?'重试成功':'未获得成功回执，请核对博客端';
}
