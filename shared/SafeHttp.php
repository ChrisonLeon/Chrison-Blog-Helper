<?php
// Self-contained: distributed with the server and each plugin.
final class CbhSafeHttp
{
    public static function publicIp($ip)
    {
        // Fail closed on special-use IPv4; IPv6-only targets are not yet supported.
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
        $n = unpack('N', inet_pton($ip))[1];
        foreach (array('0.0.0.0/8','100.64.0.0/10','192.0.0.0/24','192.0.2.0/24','192.88.99.0/24','198.18.0.0/15','198.51.100.0/24','203.0.113.0/24','224.0.0.0/3') as $range) {
            list($base,$bits)=explode('/',$range);
            $b=unpack('N',inet_pton($base))[1]; $mask=(0xffffffff << (32-(int)$bits)) & 0xffffffff;
            if (($n & $mask) === ($b & $mask)) return false;
        }
        return true;
    }
    public static function target($url, $allowHttp = false, $extraPorts = array())
    {
        if (!is_string($url) || strlen($url)>2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) return null;
        $p = parse_url($url);
        if (!$p || empty($p['host']) || isset($p['user']) || isset($p['pass']) || isset($p['fragment'])) return null;
        $scheme = strtolower($p['scheme'] ?? '');
        if ($scheme !== 'https' && !($allowHttp && $scheme === 'http')) return null;
        $host = strtolower($p['host']);
        $port = (int)($p['port'] ?? ($scheme==='https' ? 443 : 80));
        // Nonstandard ports intentionally unsupported until explicitly policy-approved.
        if ($port<1||$port>65535||($port!==($scheme==='https'?443:80)&&!in_array($port,$extraPorts,true))) return null;
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ips = array($host);
        } else {
            if (!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $host)) return null;
            $ips = @gethostbynamel($host);
        }
        if (!$ips) return null;
        foreach ($ips as $ip) if (!self::publicIp($ip)) return null;
        return array($host,$port,$ips[0]);
    }
    private static function handle($url,$target,$body,$timeout,$maxBytes,&$raw)
    {
        list($host,$port,$ip)=$target;$raw='';$ch=curl_init($url);
        $opts=array(CURLOPT_RETURNTRANSFER=>false,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_CONNECTTIMEOUT=>min(5,$timeout),CURLOPT_TIMEOUT=>$timeout,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_PROXY=>'',CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,
            CURLOPT_RESOLVE=>array($host.':'.$port.':'.$ip),
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$raw,$maxBytes){
                if(strlen($raw)+strlen($chunk)>$maxBytes)return 0;
                $raw.=$chunk;return strlen($chunk);
            });
        if($body!==null){
            $opts[CURLOPT_POST]=true;$opts[CURLOPT_POSTFIELDS]=$body;
            $opts[CURLOPT_HTTPHEADER]=array('Content-Type: application/json','Expect:');
        }
        curl_setopt_array($ch,$opts);return $ch;
    }
    // Pin checked address, prohibit redirects/proxies and never retry POST automatically.
    public static function request($url,$body,$timeout,$maxBytes,$allowHttp=false,$extraPorts=array())
    {
        $target=self::target($url,$allowHttp,$extraPorts);
        if(!$target||!function_exists('curl_init'))return array(false,0,'unsafe_target',false);
        $raw='';$ch=self::handle($url,$target,$body,$timeout,$maxBytes,$raw);
        $ok=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_errno($ch);curl_close($ch);
        return array($ok===false?false:$raw,$code,$err?'transport_'.$err:'',true);
    }
    public static function imageType($data)
    {
        if(!is_string($data)||strlen($data)<32||strlen($data)>10*1024*1024)return null;
        $info=@getimagesizefromstring($data);
        if(!$info||$info[0]<1||$info[1]<1||$info[0]*$info[1]>24000000)return null;
        $types=array(IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_GIF=>'gif',IMAGETYPE_WEBP=>'webp');
        return $types[$info[2]]??null;
    }
    // Bounded concurrency: three images at a time, max 10 MiB each, max 40 MiB total.
    public static function images($urls,$allowHttp=true)
    {
        if(!function_exists('curl_multi_init'))return array();
        $result=array();$start=microtime(true);$bytes=0;
        foreach(array_chunk(array_slice($urls,0,9),3,true) as $batch){
            $remaining=(int)(40-(microtime(true)-$start));
            if($remaining<1||$bytes>=40*1024*1024)break;
            $mh=curl_multi_init();$handles=array();$raw=array();$done=array();
            $cap=min(10*1024*1024,max(1,(int)((40*1024*1024-$bytes)/count($batch))));
            foreach($batch as $i=>$url){
                $target=self::target($url,$allowHttp);
                if(!$target)continue;
                $raw[$i]='';$handles[$i]=self::handle($url,$target,null,min(10,$remaining),$cap,$raw[$i]);
                curl_multi_add_handle($mh,$handles[$i]);
            }
            if($handles){
                do {
                    $status=curl_multi_exec($mh,$active);
                    while($info=curl_multi_info_read($mh)){
                        foreach($handles as $i=>$handle)if($info['handle']===$handle)$done[$i]=$info['result']===CURLE_OK;
                    }
                    if($active&&curl_multi_select($mh,0.2)===-1)usleep(10000);
                }while(($status===CURLM_CALL_MULTI_PERFORM||$active)&&$status!==CURLM_BAD_HANDLE&&microtime(true)-$start<40);
            }
            foreach($handles as $i=>$ch){
                $http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
                if(!empty($done[$i])&&$http>=200&&$http<300&&self::imageType($raw[$i])){
                    $result[$i]=$raw[$i];$bytes+=strlen($raw[$i]);
                }
                curl_multi_remove_handle($mh,$ch);curl_close($ch);
            }
            curl_multi_close($mh);
        }
        ksort($result);return $result;
    }
}
