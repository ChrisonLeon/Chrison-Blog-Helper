<?php
// Offline regression of the actual central code; transport and storage are deterministic fixtures.
if(PHP_SAPI!=='cli')exit(2);
require is_file(__DIR__.'/../shared/Protocol.php')?__DIR__.'/../shared/Protocol.php':'/opt/cbh-shared/Protocol.php';
require is_file(__DIR__.'/../server/src/Forward.php')?__DIR__.'/../server/src/Forward.php':'/var/www/html/src/Forward.php';
$secret='synthetic-fixture-secret-2027';
$config=['api_url'=>'https://fixture.example/push','secret'=>$secret];
$pins=[];$requests=[];$mode='legacy';
function cbh_cfg($key,$default=null){return $default;}
function cbh_write_log($level,$action,$data){}
function cbh_table($table){return 'cbh_'.$table;}
function cbh_fetch($sql,$args){global $pins;return isset($pins[$args[0]][$args[1]])?['protocol'=>$pins[$args[0]][$args[1]]]:null;}
function cbh_query($sql,$args=[]){global $pins;if(strpos($sql,'blog_capability')!==false)$pins[$args[0]][$args[1]]=max($args[2],$pins[$args[0]][$args[1]]??0);}
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
final class CbhSafeHttp {
    public static function request($url,$json,$timeout,$maxBytes,$http=false,$ports=[]){
        global $mode,$secret,$requests;
        $p=json_decode($json,true);$v=$p['protocol']??1;$requests[]=[$v,$p['action']];
        $response=function($data,$status=200,$error=''){return [json_encode($data),$status,$error,true];};
        if($mode==='timeout')return [false,0,'transport_28',true];
        if($mode==='blocked')return [false,0,'unsafe_target',false];
        if($mode==='server-error')return $response(['code'=>403,'msg'=>'error'],503);
        if($mode==='redirect')return $response(['code'=>403,'msg'=>'redirect'],302);
        if($mode==='non-json')return ['html',200,'',true];
        if($mode==='unsigned-success')return $response(['code'=>0,'msg'=>'pong']);
        if($mode==='claimed-v2')return $response(['code'=>403,'data'=>['protocols'=>[2]]]);
        if($mode==='legacy'||$mode==='legacy-wrong-key'||$mode==='v1-claims-v2'){
            if($v===2)return $response(['code'=>403,'msg'=>'legacy sign mismatch']);
            if($mode==='legacy-wrong-key')return $response(['code'=>403,'msg'=>'wrong key']);
            if($mode==='v1-claims-v2')return $response(['code'=>0,'msg'=>'pong','data'=>['protocols'=>[1,2]]]);
            return $response(['code'=>0,'msg'=>'pong']);
        }
        if($v===1)return $response(['code'=>403,'data'=>['protocols'=>[2]]]);
        check(CbhProtocol::validV2($p,$secret),'valid outgoing signed V2 ping');
        $r=['code'=>0,'msg'=>'pong','data'=>['protocols'=>$mode==='dual-v2'?[1,2]:[2]]];
        $r['receipt']=hash_hmac('sha256',$p['requestId'].':'.CbhProtocol::json($r),$secret);
        if($mode==='bad-receipt')$r['receipt']=str_repeat('0',64);
        return $response($r);
    }
}
function discover($id,$config,$expected,$calls,$ping=false){
    global $requests;$requests=[];
    list($protocol,$res)=cbh_discover_protocol($id,$config,10,$ping);
    check($protocol===$expected&&$requests===$calls,'protocol and read-only request sequence: '.$id);
    return $res;
}
$both=[[2,'ping'],[1,'ping']];
$one=[[2,'ping']];
check(discover('old',$config,1,$both)[0],'legacy explicit reject then positive V1 ping');
check(cbh_protocol_for('old',$config)===1,'legacy protocol stored');
$mode='v2';
check(discover('old',$config,2,$one)[0],'same binding after plugin upgrade automatically pins V2');
check(cbh_protocol_for('old',$config)===2,'V2 stored');
discover('old',$config,2,[]);
$requests=[];
$rejected=cbh_send_blog('old',$config,'status','xm',['emojiId'=>'xm'],10,1);
check(!$rejected[0]&&!$rejected[3]&&$requests===[],'direct V1 send blocked for a pinned binding');
$mode='legacy';check(!discover('old',$config,2,$one,true)[0],'pinned V2 refuses downgraded connector');
cbh_record_protocol('old',$config,1);check(cbh_protocol_for('old',$config)===2,'late V1 result cannot erase pin');
$changed=$config;$changed['secret']='another-fixture-secret';
check(cbh_protocol_for('old',$changed)===0&&cbh_protocol_for('old',$config)===2,'changed credential requires discovery without erasing original pin');
foreach(['timeout','blocked','server-error','redirect','non-json','unsigned-success','claimed-v2','bad-receipt'] as $mode){
    check(!discover($mode,$config,0,$one)[0],'no fallback on '.$mode);
}
foreach(['legacy-wrong-key','v1-claims-v2'] as $mode)check(!discover($mode,$config,0,$both)[0],'legacy not confirmed: '.$mode);
$mode='dual-v2';check(discover('transition',$config,2,$one,true)[0],'existing dual-protocol plugin automatically uses V2');
$mode='v2';check(discover('fresh_v2',$config,2,$one,true)[0],'fresh strict plugin works with signed ping');
echo "PASS protocol negotiation and anti-downgrade regression\n";
