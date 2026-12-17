<?php
declare(strict_types=1);

const PUBLIC_MIRROR='https://raw.githubusercontent.com/BKarimi1390/Premium-Proxy/catalog/catalog.json';

// This is a fixed HTTPS source controlled by the project. Client-supplied
// locations, redirects and unverified TLS are never accepted.
function getMirror(): string {
    if(httpsTransport()==='curl'){
        $ch=curl_init(PUBLIC_MIRROR);
        curl_setopt_array($ch,[CURLOPT_TIMEOUT=>4,CURLOPT_CONNECTTIMEOUT=>3,
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_MAXFILESIZE=>2000000,CURLOPT_USERAGENT=>'PremiumProxies/18.1']);
        $body=curl_exec($ch);
        return curl_getinfo($ch,CURLINFO_RESPONSE_CODE)===200?(string)$body:'';
    }
    if(httpsTransport()==='streams'){
        $context=stream_context_create(['http'=>['timeout'=>4,'follow_location'=>0,'user_agent'=>'PremiumProxies/18.1']]);
        $body=@file_get_contents(PUBLIC_MIRROR,false,$context,0,2000001);
        return strpos($http_response_header[0]??'',' 200 ')!==false?(string)$body:'';
    }
    return '';
}

function checkedMirror(string $body,int $last,int $size,int $now):array {
    if(!$body || strlen($body)>2000000)return [];
    $items=json_decode($body,true,16);
    if(!is_array($items) || !isCatalogList($items) || count($items)<max(1,$size*.75) || count($items)>5000)return [];
    $stamp=$items[0]['synced_at']??0;
    if(!is_int($stamp) || $stamp<=$last || $stamp<$now-7200 || $stamp>$now+30)return [];
    $seen=[];
    foreach($items as $row){
        if(!validEntry($row) || isset($seen[$row['id']]) || !is_array($row['pings']??null))return [];
        $seen[$row['id']]=true;
    }
    $items[0]['via']='mirror';
    return $items;
}

// Called only inside the same lock as the direct downloader.
function tryMirror(array $stats,int $maxAge=7200):bool {
    if(getenv('GITHUB_ACTIONS')==='true' || getenv('PP_MIRROR')==='0')return false;
    try{
        static $download;
        $download=$download??getMirror();
        $rows=checkedMirror($download,$stats['last_update']??0,$stats['count']??0,time());
        if(!$rows || time()-$rows[0]['synced_at']>=$maxAge)return false;
        saveCatalog($rows,FILE_POOL);
        if(is_file(CHECKPOINT))@unlink(CHECKPOINT);
        if(time()-$rows[0]['synced_at']>=SYNC_INTERVAL)
            file_put_contents(COOLDOWN,(string)(time()+max(180,waitForRetry())));
        return true;
    }catch(Throwable $e){
        error_log('Catalog mirror unavailable');
        return false;
    }
}
