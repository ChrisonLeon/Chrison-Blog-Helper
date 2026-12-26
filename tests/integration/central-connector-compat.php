<?php
// Execute the actual central forwarding functions against the disposable CMS HTTP server.
// Never shipped in production. The new central's transport is replaced ONLY in this test process,
// because its real SSRF guard correctly rejects loopback. The CMS still runs unmodified plugin code.
if(PHP_SAPI!=='cli'||getenv('CBH_TEST_COMPAT')!=='1')exit(2);
$mode=$argv[1]??'';
$url=$argv[2]??'';
$allowed=['http://127.0.0.1:18881/usr/plugins/BlogHelper/push.php','http://127.0.0.1:18882/index.php?rest_route=/blog-helper/v1/push'];
if(!in_array($url,$allowed,true)||!in_array($mode,['old','old-rejected','new-v1','new-v1-rejected','new-v2','new-v2-probe','auto-v1','auto-v2'],true))exit(2);
$secret='fixture-connector-secret-2027';
$config=['api_url'=>$url,'secret'=>$secret];

if(in_array($mode,['old','old-rejected'],true)){
    // A read-only snapshot of only the actual old core.php plus a synthetic log-off config.
    require '/legacy-compat/central/core.php';
    $send=function($a,$key,$extra,$requestId=null)use($config){return cbh_forward_to_blog('compat_fixture_old_central',$config,$a,$key,$extra,15);};
}else{
    require __DIR__.'/../../shared/Protocol.php';
    final class CbhSafeHttp {
        public static function request($url,$body,$timeout,$maxBytes,$allowHttp=false,$extraPorts=[]){
            global $allowed;
            if(!in_array($url,$allowed,true))throw new RuntimeException('Fixture transport destination rejected');
            $raw='';$ch=curl_init($url);
            curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>min(15,$timeout),CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_HTTPHEADER=>['Content-Type: application/json','Expect:'],CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$raw,$maxBytes){if(strlen($raw)+strlen($chunk)>$maxBytes)return 0;$raw.=$chunk;return strlen($chunk);}]);
            $ok=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=(string)curl_error($ch);curl_close($ch);
            return [$ok===false?false:$raw,$code,$err,true];
        }
    }
    function cbh_cfg($key,$default=null){return $default;}
    function cbh_write_log($level,$tag,$data){}
    require __DIR__.'/../../server/src/Forward.php';
    $protocol=in_array($mode,['new-v1','new-v1-rejected'],true)?1:2;
    // In-memory capability store exercises the actual central negotiation against real CMS.
    function cbh_table($table){return $table;}
    function cbh_fetch($sql,$args){global $pins;return isset($pins[$args[0]][$args[1]])?['protocol'=>$pins[$args[0]][$args[1]]]:null;}
    function cbh_query($sql,$args=[]){global $pins;if(strpos($sql,'blog_capability')!==false)$pins[$args[0]][$args[1]]=max($args[2],$pins[$args[0]][$args[1]]??0);}
    $pins=[];

    $send=function($a,$key,$extra,$requestId=null)use($config,$protocol,$mode){
        $openid='compat_fixture_new_central';
        $choosen=$protocol;
        if(in_array($mode,['auto-v1','auto-v2'],true)){
            list($choosen,$probe)=cbh_discover_protocol($openid,$config,15,$a==='ping');
            if($choosen!==($mode==='auto-v1'?1:2))throw new RuntimeException('Unexpected auto protocol '.$choosen);
            if($a==='ping')return $probe;
        }
        return cbh_send_blog($openid,$config,$a,$key,$extra,15,$choosen,$requestId);
    };
}
function compat_ok($res,$mode,$action){
    if(!$res[0])throw new RuntimeException($mode.' '.$action.' failed: '.$res[1]);
    $data=json_decode((string)$res[2],true);
    if(!is_array($data)||(int)$data['code']!==0)throw new RuntimeException('Unexpected response');
    echo "PASS cross-version $mode $action\n";
    return $data;
}
if($mode==='new-v2-probe'){
    $res=$send('ping','',[]);
    if($res[0])throw new RuntimeException('Old plugin unexpectedly accepted V2 receipt');
    echo "PASS cross-version V2 probe refuses old plugin; no V2 business request sent\n";exit;
}
if(in_array($mode,['old-rejected','new-v1-rejected'],true)){
    foreach([['ping','',[]],['steps','1',['steps'=>1]],['status','xm',['emojiId'=>'xm']],['storys','never publish',['title'=>'never publish','content'=>'legacy rejected']]] as $args){
        $res=$send(...$args);if($res[0]||(json_decode((string)$res[2],true)['code']??null)!==403)throw new RuntimeException('Strict plugin accepted legacy '.$args[0]);
        echo "PASS $mode rejects ".$args[0]."\n";
    }
    exit;
}
compat_ok($send('ping','',[]),$mode,'ping');
compat_ok($send('steps','456',['steps'=>456]),$mode,'steps');
compat_ok($send('status','xm',['emojiId'=>'xm','emojiName'=>'开心','emoji'=>'','customText'=>'跨版本验证']),$mode,'status');
$title='CBH integration '.$mode.' '.bin2hex(random_bytes(5));
$payload=['title'=>$title,'content'=>'跨版本正文','tags'=>['fixture'],'images'=>[],'imagePosition'=>'bottom','imageLayout'=>'none','location'=>['name'=>'测试地点','address'=>'','latitude'=>null,'longitude'=>null]];
$id=bin2hex(random_bytes(16));
$first=compat_ok($send('storys',$title,$payload,$id),$mode,'storys');
if(in_array($mode,['new-v2','auto-v2'],true)){
    $second=compat_ok($send('storys',$title,$payload,$id),$mode,'storys retry fresh timestamp/nonce');
    if(($first['data']??null)!==($second['data']??null))throw new RuntimeException('V2 retry receipt mismatch');
    $changed=$payload;$changed['content']='使用有效签名但更改内容';
    $bad=$send('storys',$title,$changed,$id);$body=json_decode((string)$bad[2],true);
    if($bad[0]||($body['code']??null)!==403)throw new RuntimeException('Signed conflicting requestId accepted');
    echo "PASS cross-version authenticated conflicting requestId rejected\n";
}
