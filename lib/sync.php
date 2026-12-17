<?php
declare(strict_types=1);
require_once __DIR__.'/catalog.php';
require_once __DIR__.'/mirror.php';

const SOURCE='https://proxybolt.link/api/proxies';
// 15 records/page. Keep a single sequential stream below 60 requests/min.
const PAGE_INTERVAL=1.15;
class SourceLimited extends RuntimeException {}
class TemporaryFailure extends RuntimeException {}

function fetchPage(int $offset): array {
    $url=SOURCE.'?platform=all&offset='.$offset.'&locale=en';
    if(httpsTransport()==='none')throw new TemporaryFailure('HTTPS disabled');
    if(httpsTransport()==='streams'){
        $context=stream_context_create(['http'=>[
            'timeout'=>10,'follow_location'=>0,'ignore_errors'=>true,
            'header'=>"Accept: application/json\r\nUser-Agent: PremiumProxies/18.3\r\nConnection: close"
        ],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $data=@file_get_contents($url,false,$context,0,1500001);
        $headers=$http_response_header??[];
        if(strpos($headers[0]??'',' 429 ')!==false){
            $delay=300;
            foreach($headers as $header)if(stripos($header,'Retry-After:')===0){
                $value=trim(substr($header,12));
                $delay=max($delay,is_numeric($value)?(int)$value:strtotime($value)-time());
            }
            file_put_contents(COOLDOWN,(string)(time()+$delay));
            throw new SourceLimited('Source rate limit');
        }
        if(strpos($headers[0]??'',' 200 ')===false || !$data || strlen($data)>1500000)
            throw new TemporaryFailure('Source unavailable over HTTPS');
        return json_decode($data,true,16,JSON_THROW_ON_ERROR);
    }
    // Reuse the TLS session and keep-alive connection between source pages.
    static $curl=null;
    if(!$curl)$curl=curl_init();
    curl_setopt($curl,CURLOPT_URL,$url);
    $buffer='';
    $delay=300;
    curl_setopt_array($curl,[
        CURLOPT_HTTPHEADER=>['Accept: application/json'],
        CURLOPT_USERAGENT=>'PremiumProxies/18.3',
        CURLOPT_CONNECTTIMEOUT=>4, CURLOPT_TIMEOUT=>10,
        CURLOPT_HEADERFUNCTION=>static function($ch,$line)use(&$delay){
            if (stripos($line,'Retry-After:')===0) {
                $value=trim(substr($line,12));
                $delay=max($delay,is_numeric($value)?(int)$value:strtotime($value)-time());
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$buffer){
            if (strlen($buffer)+strlen($chunk)>1500000) return 0;
            $buffer.=$chunk;
            return strlen($chunk);
        }
    ]);
    $ok=curl_exec($curl);
    if(curl_getinfo($curl,CURLINFO_RESPONSE_CODE)===429) {
        file_put_contents(COOLDOWN,(string)(time()+$delay));
        throw new SourceLimited('Source rate limit');
    }
    if (!$ok || curl_getinfo($curl,CURLINFO_RESPONSE_CODE)!==200)
        throw new TemporaryFailure('Source unavailable at offset '.$offset.' ('.curl_getinfo($curl,CURLINFO_RESPONSE_CODE).', curl '.curl_errno($curl).')');
    return json_decode($buffer,true,16,JSON_THROW_ON_ERROR);
}

function sourceCard(string $html): ?array {
    if (!preg_match('/data-card\s+data-id="(\d+)"/',$html,$id) ||
        !preg_match('~tg://proxy\?server=([^&"]+)&port=(\d+)&secret=([^&"\s]+)~',html_entity_decode($html,ENT_QUOTES|ENT_HTML5,'UTF-8'),$link)) return null;
    $host=rawurldecode($link[1]);
    $secret=rawurldecode($link[3]);
    $cc='';
    if (preg_match('/class="flag"[^>]*>\s*([\x{1F1E6}-\x{1F1FF}])([\x{1F1E6}-\x{1F1FF}])/u',$html,$flag)) {
        $cc=chr(ord($flag[1][3])-0xa6+97).chr(ord($flag[2][3])-0xa6+97);
    } elseif (preg_match('/class="country">\s*Telegram proxy\s+([^<]+)</',$html,$name)) {
        $cc=array_search(trim($name[1]),dictionaries()['en'],true)?:$cc;
    }
    if(!isset(dictionaries()['en'][$cc]))$cc='';
    $pings=[];
    if (preg_match('/title="🇮🇷\s*(\d*)\s*·\s*🇷🇺\s*(\d*)\s*·\s*🇨🇳\s*(\d*)/u',$html,$ms)){
        foreach(['ir','ru','cn'] as $i=>$region)$pings[$region]=$ms[$i+1]!==''?(int)$ms[$i+1]:null;
    }
    $devices=preg_match('/^[0-9a-f]+$/iD',$secret)?DEVICES:(stripos($secret,'ee')===0?['android']:['android','ios']);
    $p=['id'=>(int)$id[1],'host'=>$host,'port'=>(int)$link[2],'secret'=>$secret,'status'=>'online','cc'=>$cc,
        'country'=>dictionaries()['en'][$cc]??'Unknown','platforms'=>$devices,'pings'=>$pings,
        'likes'=>preg_match('/data-like-count="true">\s*(\d+)/',$html,$up)?(int)$up[1]:0,
        'dislikes'=>preg_match('/data-like-count="false">\s*(\d+)/',$html,$down)?(int)$down[1]:0];
    return validEntry($p)?$p:null;
}

function collectPages(callable $fetch,array $old,array &$progress, int $budget): ?array {
    $start=microtime(true);
    $items=$progress['items']??[];
    $offset=$progress['offset']??0;
    for($page=$progress['page']??0;$page<200;$page++){
        $wait=($progress['requested']??0)+PAGE_INTERVAL-microtime(true);
        // Don't sleep just to yield a checkpoint to the next HTTP request.
        if(microtime(true)-$start+max(0,$wait)>=$budget)return null;
        if($wait>0) usleep((int)ceil($wait*1e6));
        if (microtime(true)-$start>=$budget) return null;
        $progress['requested']=microtime(true);
        try{
            $data=$fetch($offset);
            unset($progress['transient']);
        }catch(TemporaryFailure $e){
            // Only retry temporary transport errors. Never retry a 429 here.
            $tries=($progress['transient']??0)+1;
            $progress['transient']=$tries;
            if($tries>1)throw $e;
            if($budget<20)return null;
            usleep(1500000);
            $progress['requested']=microtime(true);
            $data=$fetch($offset);
            unset($progress['transient']);
        }
        if (!is_string($data['html']??null) || !is_bool($data['done']??null))
            throw new RuntimeException('Invalid source page');
        $count=preg_match_all('~<article\b[^>]*data-card[^>]*>.*?</article>~s',$data['html'],$cards);
        if (!$count && (!$data['done'] || trim($data['html'])!=='')) throw new RuntimeException('Unexpected empty page');
        $batch=[];
        $known=count($items);
        foreach($cards[0] as $html){
            if($entry=sourceCard($html)){
                $items[$entry['id']]=$entry;
                $batch[]=$entry;
            }
        }
        // A single malformed public link must not invalidate 80 healthy pages.
        $rejected=$count-count($batch);
        if($rejected>1 || ($count && !$batch))throw new RuntimeException('Invalid source page');
        $progress['skipped']=($progress['skipped']??0)+$rejected;
        if($count && count($items)===$known)throw new RuntimeException('Source repeated a page');
        if(!$data['done'] && ($data['next']??null)!==$offset+$count)throw new RuntimeException('Inconsistent pagination');
        if($fetch==='fetchPage') updateDomainCountries($batch);
        if ($data['done']) {
            if($progress['skipped']>max(1, count($items)*.02))throw new RuntimeException('Excess invalid records');
            if (!$items || count($items)<count($old)*.75) throw new RuntimeException('Unexpected drop in catalog size');
            return array_values($items);
        }
        $offset=$data['next'];
        $progress['items']=$items;
        $progress['offset']=$offset;
        $progress['page']=$page+1;
    }
    throw new RuntimeException('Page limit exceeded');
}

function saveCatalog(array $rows,string $path): void {
    $encoded=json_encode($rows,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $tmp=$path.'.'.bin2hex(random_bytes(6)).'.tmp';
    try {
        if (file_put_contents($tmp,$encoded)!==strlen($encoded) || !rename($tmp,$path))
            throw new RuntimeException('Catalog write failed');
    } finally {
        if (file_exists($tmp)) unlink($tmp);
    }
}
function isFresh(int $last, string $mode, int $now): bool {
    if (!$last || $mode==='force') return false;
    return $now-$last < ($mode==='manual' ? MANUAL_INTERVAL : SYNC_INTERVAL);
}

function syncNow(string $mode='auto'): string {
    $fp=@fopen(__DIR__.'/../data/sync.lock','c+');
    if(!$fp) throw new RuntimeException('Data directory must be writable');
    try{
        if(!flock($fp,LOCK_EX|LOCK_NB)) return 'busy';
        if(waitForRetry())return httpsTransport()==='none'?'disabled':'limited';
        if(httpsTransport()==='none'){
            file_put_contents(COOLDOWN,(string)(time()+300));
            return 'disabled';
        }
        $progress=pendingSync();
        try { [$previous,$stats]=catalog(); } catch(Throwable $e) { $previous=$stats=[]; }
        if(!$progress && $previous && isFresh((int)$stats['last_update'],$mode,time())) return 'cached';
        $baseline=$stats;
        if(!$previous && is_file(STARTER)){
            try{[, $baseline]=catalog(STARTER);}catch(Throwable $e){}
        }
        // One fresh HTTPS snapshot can replace dozens of page requests.
        // Old snapshots are useful only if a direct refresh fails.
        $triedMirror=(!$progress || !empty($progress['transient'])) && $mode!=='force' && getenv('GITHUB_ACTIONS')!=='true';
        if($triedMirror && tryMirror($baseline,SYNC_INTERVAL))return 'updated';
        $progress['started']??=time();
        try {
            $items=collectPages('fetchPage',$previous,$progress,PHP_SAPI==='cli'?360:8);
        } catch(SourceLimited $e) {
            if($mode!=='force' && tryMirror($baseline))return 'updated';
            saveCatalog($progress,CHECKPOINT);
            return 'limited';
        } catch(TemporaryFailure $e) {
            if($mode!=='force' && tryMirror($baseline))return 'updated';
            // Save completed pages but never replace a good snapshot on network failure.
            saveCatalog($progress,CHECKPOINT);
            file_put_contents(COOLDOWN,(string)(time()+60));
            throw $e;
        } catch(Throwable $e) {
            if($mode!=='force' && tryMirror($baseline))return 'updated';
            if(is_file(CHECKPOINT)) unlink(CHECKPOINT);
            file_put_contents(COOLDOWN,(string)(time()+60));
            throw $e;
        }
        if($items===null) {
            saveCatalog($progress,CHECKPOINT);
            return 'partial';
        }
        if(count($items)<($baseline['count']??0)*.75){
            if(is_file(CHECKPOINT))@unlink(CHECKPOINT);
            file_put_contents(COOLDOWN,(string)(time()+60));
            throw new RuntimeException('Incomplete catalog');
        }
        $items[0]['synced_at']=time();
        saveCatalog($items,FILE_POOL);
        if(is_file(CHECKPOINT)) unlink(CHECKPOINT);
        rewind($fp);
        ftruncate($fp,0);
        fwrite($fp,(string)time());
        fflush($fp);
        return 'updated';
    }finally{ fclose($fp); }
}
