<?php
declare(strict_types=1);
// A short-lived GitHub Actions identity binds the exact catalog bytes to our
// main-branch workflow. No shared password is distributed with the site.
const DELIVERY_URL='https://matora.ir/proxy/api.php?delivery=1';
const REPO_NAME='BKarimi1390/Premium-Proxy';
const KEY_SOURCE='https://token.actions.githubusercontent.com/.well-known/jwks';

function fromUrl64(string $s):string {
    if(!preg_match('/^[A-Za-z0-9_-]+$/D',$s))throw new InvalidArgumentException('Malformed base64url');
    $bytes=base64_decode(strtr($s,'-_','+/'),true);
    if($bytes===false)throw new InvalidArgumentException('Invalid base64url');
    return $bytes;
}

// Encode the two public JWK integers for OpenSSL's SubjectPublicKeyInfo reader.
function githubPem(array $jwk):string {
    $der=static function(int $type,string $data):string {
        $size=strlen($data);
        return chr($type).($size<128?chr($size):($size<256?"\x81".chr($size):"\x82".pack('n',$size))).$data;
    };
    $integer=static function(string $value)use($der):string {
        $bytes=fromUrl64($value);
        return $der(2,ord($bytes[0])>=128?"\0".$bytes:$bytes);
    };
    $rsa=$der(48,$integer($jwk['n']).$integer($jwk['e']));
    $info=$der(48,hex2bin('300d06092a864886f70d0101010500').$der(3,"\0".$rsa));
    return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($info),64,"\n")."-----END PUBLIC KEY-----\n";
}

function githubKeys(): array {
    $path=dirname(FILE_POOL).'/github-keys.json';
    $cache=json_decode((string)@file_get_contents($path),true);
    $keys=$cache?:json_decode(file_get_contents(__DIR__.'/github-keys.json'),true);
    $age=time()-($keys['checked']??0);
    // Refresh only from GitHub's fixed HTTPS endpoint. Don't follow token URLs.
    $last=dirname(FILE_POOL).'/keys-attempt.txt';
    if($age>=86400 && (int)@file_get_contents($last)<time()-3600 && @file_put_contents($last,(string)time())){
        try{
            $response='';
            if(httpsTransport()==='curl'){
                $ch=curl_init(KEY_SOURCE);
                curl_setopt_array($ch,[CURLOPT_TIMEOUT=>4,CURLOPT_FOLLOWLOCATION=>false,
                    CURLOPT_RETURNTRANSFER=>true,CURLOPT_MAXFILESIZE=>65536]);
                $response=curl_exec($ch);
                if(curl_getinfo($ch,CURLINFO_RESPONSE_CODE)!==200)$response='';
            }elseif(httpsTransport()==='streams'){
                $ctx=stream_context_create(['http'=>['timeout'=>4,'follow_location'=>0]]);
                $response=@file_get_contents(KEY_SOURCE,false,$ctx,0,65536);
            }
            $new=json_decode((string)$response,true);
            if(!empty($new['keys']) && is_array($new['keys'])){
                $new['checked']=time();
                saveCatalog($new,$path);
                return $new['keys'];
            }
        }catch(Throwable $e){error_log('GitHub key refresh unavailable');}
    }
    return $age<=90*86400 ? $keys['keys'] : [];
}

function verifyDelivery(string $jwt,string $body,array $keys):bool {
    try{
        $parts=explode('.',$jwt);
        if(count($parts)!==3 || strlen($jwt)>12000)return false;
        [$head,$claims,$sig]=$parts;
        $h=json_decode(fromUrl64($head),true,8,JSON_THROW_ON_ERROR);
        if(($h['alg']??null)!=='RS256' || empty($h['kid']) || isset($h['crit']))return false;
        $pem=null;
        foreach($keys as $key){
            if($key['kid']===$h['kid'] && $key['kty']==='RSA' && ($key['alg']??'RS256')==='RS256' && ($key['use']??'sig')==='sig'){
                $pem=githubPem($key);
                break;
            }
        }
        if(!$pem || openssl_verify("$head.$claims",fromUrl64($sig),$pem,OPENSSL_ALGO_SHA256)!==1)return false;
        $c=json_decode(fromUrl64($claims),true,12,JSON_THROW_ON_ERROR);
        $required=[
            'iss'=>'https://token.actions.githubusercontent.com',
            'aud'=>DELIVERY_URL.'#'.hash('sha256',$body),
            'repository'=>REPO_NAME,'repository_id'=>'1340415865','repository_owner_id'=>'292703579',
            'ref'=>'refs/heads/main',
            'workflow_ref'=>REPO_NAME.'/.github/workflows/refresh.yml@refs/heads/main'
        ];
        foreach($required as $k=>$v)if(($c[$k]??null)!==$v)return false;
        $now=time();
        return in_array($c['event_name']??'',['schedule','workflow_dispatch'],true)
            && is_int($c['exp']??null) && is_int($c['iat']??null) && is_int($c['nbf']??null)
            && $c['exp']>$now && $c['iat']>=$now-600 && $c['iat']<=$now+30 && $c['nbf']<=$now+30;
    }catch(Throwable $e){return false;}
}
