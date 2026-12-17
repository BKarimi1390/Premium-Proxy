<?php
declare(strict_types=1);

const GEO_CACHE = __DIR__.'/../data/dns-countries.json';
const GEO_FRESH = 3*86400;
const GEO_MAX_AGE = 30*86400;

function locationHost(string $host): string {
    return strtolower(rtrim(trim($host),'.'));
}

// DB-IP Lite ranges cover the address space, including explicit gaps (zz).
// A row is the first address of the range in network byte order, then two letters.
function addressCountry(string $ip): string {
    static $files=[];
    if(!function_exists('inet_pton'))return '';
    $address=@inet_pton($ip);
    if($address===false) return '';
    if(strlen($address)===16 && substr($address,0,12)===str_repeat(chr(0),10)."\xff\xff")
        return addressCountry(inet_ntop(substr($address,12)));
    if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return '';
    $n=strlen($address);
    $file=$n===4?'v4.bin':'v6.bin';
    $bytes=$files[$file]??=(@file_get_contents(__DIR__.'/geo/'.$file)?:'');
    $stride=$n+2;
    if($bytes==='' || strlen($bytes)%$stride!==0) return '';
    $lo=0;
    $hi=intdiv(strlen($bytes),$stride);
    while($lo+1<$hi){
        $mid=intdiv($lo+$hi,2);
        if(strcmp(substr($bytes,$mid*$stride,$n),$address)<=0) $lo=$mid;
        else $hi=$mid;
    }
    $cc=substr($bytes,$lo*$stride+$n,2);
    return $cc!=='zz' && isset(dictionaries()['en'][$cc]) ? $cc : '';
}

function domainCountries(): array {
    static $base;
    if(!isset($base)){
        $hints=json_decode((string)@file_get_contents(__DIR__.'/geo/hints.json'),true);
        $base=[];
        foreach($hints['countries']??[] as $key=>$cc)
            $base[$key]=['cc'=>$cc,'at'=>$hints['observed']];
    }
    $cache=json_decode((string)@file_get_contents(GEO_CACHE),true);
    return (is_array($cache)?$cache:[])+$base;
}

// Estimate a location only from a source label or a matched IP / domain record.
// A domain suffix alone is never evidence of a server's location.
function locateEntry(array $row,array $cache): array {
    $host=locationHost($row['host']);
    $cc=$row['cc']??'';
    $source=$row['cc_source']??'source';
    $names=dictionaries()['en'];
    if($source==='source' && is_string($cc) && isset($names[$cc])) return [$cc,'source'];
    if(filter_var($host,FILTER_VALIDATE_IP)){
        $code=addressCountry($host);
        return [$code,$code?'ip':'unknown'];
    }
    $hit=$cache[hash('sha256',$host)]??[];
    $cc=$hit['cc']??'';
    if(($hit['at']??0)>=time()-GEO_MAX_AGE && is_string($cc) && isset($names[$cc]))
        return [$cc,'dns'];
    return ['','unknown'];
}

function publicHostname(string $host):bool {
    return !filter_var($host,FILTER_VALIDATE_IP) &&
        filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME) &&
        preg_match('/\.[a-z][a-z0-9-]+$/D',$host) &&
        !preg_match('/\.(?:arpa|local|localhost|test|internal|onion|invalid|lan|home|example)$/D',$host);
}

// Never connect to a listed server. Ask a fixed HTTPS resolver for public DNS
// records only. Ambiguous answers, including different country codes, stay unknown.
function dnsCountry(array $answers): string {
    $codes=[];
    foreach($answers as $a){
        if(!in_array($a['type']??0,[1,28],true) || !is_string($a['data']??null))continue;
        $cc=addressCountry($a['data']);
        if($cc) $codes[$cc]=true;
    }
    return count($codes)===1 ? array_key_first($codes) : '';
}

function resolveCountries(array $hosts): array {
    if(!$hosts || !function_exists('curl_multi_init'))return [];
    $multi=curl_multi_init();
    $requests=[];
    foreach($hosts as $name){
        if(!publicHostname($name))continue;
        foreach(['A','AAAA'] as $type){
            $ch=curl_init('https://cloudflare-dns.com/dns-query?name='.rawurlencode($name).'&type='.$type);
            curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>['Accept: application/dns-json'],
                CURLOPT_CONNECTTIMEOUT_MS=>1000,CURLOPT_TIMEOUT_MS=>1800,
                CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false]);
            $requests[]=[$name,$ch];
            curl_multi_add_handle($multi,$ch);
        }
    }
    do {
        $code=curl_multi_exec($multi,$active);
        if($active && curl_multi_select($multi,.1)===-1)usleep(10000);
    } while($active && $code===CURLM_OK);
    $groups=[];
    foreach($requests as [$host,$ch]){
        $reply=json_decode((string)curl_multi_getcontent($ch),true);
        if(curl_getinfo($ch,CURLINFO_RESPONSE_CODE)===200 && in_array($reply['Status']??null,[0,3],true))
            $groups[$host]=array_merge($groups[$host]??[],$reply['Answer']??[]);
        curl_multi_remove_handle($multi,$ch);
    }
    curl_multi_close($multi);
    return array_map('dnsCountry',$groups);
}

// Never do DNS work on page views. Process at most one small group per source
// page, holding the catalog's sync lock. Cached data is separate from the catalog.
function updateDomainCountries(array $page): void {
    if(getenv('PP_DNS_LOOKUP')==='0')return;
    static $disabledUntil=0;
    if($disabledUntil>time())return;
    $cache=domainCountries();
    $queue=[];
    $now=time();
    foreach($page as $row){
        if(!empty($row['cc']) && ($row['cc_source']??'source')==='source')continue;
        $name=locationHost($row['host']);
        if(!publicHostname($name))continue;
        $key=hash('sha256',$name);
        $hit=$cache[$key]??[];
        if(($hit['next']??0)>$now || ($hit['at']??0)>$now-GEO_FRESH)continue;
        $queue[$key]=$name;
        if(count($queue)>=8)break;
    }
    if(!$queue)return;
    try {
        $answers=resolveCountries($queue);
        if(!$answers)$disabledUntil=time()+90;
        foreach($queue as $key=>$host){
            $cc=$answers[$host]??'';
            if($cc)$cache[$key]=['cc'=>$cc,'at'=>$now];
            else {
                // A failed lookup must not extend an old location's lifetime.
                if(isset($answers[$host])) $cache[$key]=['next'=>$now+21600];
                else $cache[$key]['next']=$now+1800;
            }
        }
        foreach($cache as $k=>$hit){
            if(($hit['at']??0)<$now-GEO_MAX_AGE && ($hit['next']??0)<$now)unset($cache[$k]);
        }
        saveCatalog($cache,GEO_CACHE);
    }catch(Throwable $e){
        $disabledUntil=time()+90;
        error_log('DNS location refresh skipped: '.$e->getMessage());
    }
}
