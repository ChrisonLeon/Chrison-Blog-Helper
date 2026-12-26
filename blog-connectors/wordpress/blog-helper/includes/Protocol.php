<?php
final class CbhProtocol
{
    public static function legacy($action,$openid,$timestamp,$nonce,$keyfield,$secret)
    {
        return hash('sha256',$action.$openid.$timestamp.$nonce.$keyfield.$secret);
    }
    public static function normalize($value)
    {
        if(!is_array($value))return $value;
        if(array_keys($value)!==range(0,count($value)-1))ksort($value,SORT_STRING);
        foreach($value as $k=>$v)$value[$k]=self::normalize($v);
        return $value;
    }
    public static function json($value)
    {
        return json_encode(self::normalize($value),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }
    public static function signature($body,$secret)
    {
        unset($body['sign'],$body['sign2']);
        return hash_hmac('sha256',self::json($body),$secret);
    }
    public static function validV2($body,$secret)
    {
        return isset($body['protocol'],$body['requestId'],$body['sign2']) &&
            $body['protocol']===2 && is_string($body['requestId']) && preg_match('/^[a-f0-9]{32}$/D',$body['requestId']) &&
            is_string($body['sign2']) && isset($body['sign']) && is_string($body['sign']) && hash_equals($body['sign2'],$body['sign']) &&
            is_string($body['openid']??null) && trim($body['openid'])===$body['openid'] &&
            is_string($body['nonce']??null) && trim($body['nonce'])===$body['nonce'] &&
            is_string($body['action']??null) && trim($body['action'])===$body['action'] &&
            hash_equals(self::signature($body,$secret),$body['sign2']);
    }
    // Key is stable for V2 retries; legacy nonce is a permanent unique request identifier.
    public static function receiptKey($body)
    {
        return hash('sha256', $body['openid']."\0".($body['protocol']??1)."\0".(($body['protocol']??1)===2?$body['requestId']:$body['nonce']));
    }
    public static function fingerprint($body)
    {
        unset($body['sign'],$body['sign2'],$body['timestamp'],$body['nonce']);
        return hash('sha256',self::json($body));
    }
}
