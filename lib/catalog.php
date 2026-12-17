<?php
declare(strict_types=1);

require_once __DIR__.'/geo.php';

const PAGE = 12;
const DEVICES = ['android','ios','desktop'];
const LANGS = ['fa'=>'فارسی', 'en'=>'English', 'ru'=>'Русский', 'zh'=>'中文'];
const STARTER = __DIR__.'/starter.json';
const FILE_POOL = __DIR__.'/../data/proxies.json';
const CHECKPOINT = __DIR__.'/../data/progress.json';
const COOLDOWN = __DIR__.'/../data/retry.txt';
const SYNC_INTERVAL = 300;
const MANUAL_INTERVAL = 30;
const RESUME_WINDOW = 600;

function isCatalogList(array $rows): bool {
    return !$rows || array_keys($rows)===range(0,count($rows)-1);
}

function httpsTransport(): string {
    if(function_exists('curl_init') && function_exists('curl_exec'))return 'curl';
    if(function_exists('ini_get') && function_exists('stream_get_wrappers') && filter_var(ini_get('allow_url_fopen'),FILTER_VALIDATE_BOOLEAN) && in_array('https',stream_get_wrappers(),true))return 'streams';
    return 'none';
}

function pendingSync(): array {
    $record = json_decode((string)@file_get_contents(CHECKPOINT),true);
    if (!is_array($record) || ($record['started']??0)<time()-RESUME_WINDOW) return [];
    return $record;
}

function waitForRetry(): int {
    return max(0,(int)@file_get_contents(COOLDOWN)-time());
}

function syncStatus(array $stats): array {
    $retry=waitForRetry();
    $progress=pendingSync();
    $stamp=(int)($stats['last_update']??0);
    $age=max(0,time()-$stamp);
    $cronOnly=getenv('PP_CRON_ONLY')==='1';
    $pending=count($progress['items']??[]);
    $startNow=$progress || ($stats['origin']??'')==='starter';
    return [
        'source'=>'ProxyBolt',
        'version'=>18,'release'=>'18.3.0',
        'server_time'=>time(),
        'catalog'=>$stats['origin']??'empty',
        'writable'=>is_writable(dirname(FILE_POOL)),
        'https'=>httpsTransport(),
        'web_enabled'=>!$cronOnly,
        'interval'=>SYNC_INTERVAL,
        'retry_after'=>$retry,
        'received'=>$pending,
        'started'=>(int)($progress['started']??0),
        'expected'=>($stats['origin']??'')==='partial'?0:($stats['count']??0),
        'in_progress'=>!empty($progress),
        'next_in'=>max($retry,$startNow ? 0 : SYNC_INTERVAL-$age),
        'manual_in'=>max($retry,$startNow ? 0 : MANUAL_INTERVAL-$age),
        'stale'=>($stats['origin']??'')==='starter' || !$stamp || $age>=SYNC_INTERVAL*2
    ];
}


function securePage(): void {
    header("Content-Security-Policy: default-src 'self'; base-uri 'none'; form-action 'self'; object-src 'none'; frame-ancestors 'self'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
}
function dictionaries(): array {
    static $dict;
    return $dict ??= json_decode(file_get_contents(__DIR__.'/countries.json'), true, 10, JSON_THROW_ON_ERROR);
}
function choice(string $key, array $choices, string $fallback): string {
    $value = $_GET[$key] ?? null;
    return in_array($value, $choices, true) ? $value : $fallback;
}
function validEntry($row): bool {
    if (!is_array($row) || ($row['status'] ?? 'online') !== 'online') return false;
    $port = $row['port'] ?? 0;
    $id = $row['id'] ?? 0;
    return is_int($id) && $id > 0 && is_int($port) && $port >= 1 && $port <= 65535
        && is_string($row['host'] ?? null) && preg_match('/^[a-zA-Z0-9._:-]{1,253}$/D',$row['host'])
        && is_string($row['secret'] ?? null) && preg_match('~^[A-Za-z0-9+/=_-]{1,1024}$~D',$row['secret'])
        && is_array($row['platforms'] ?? null) && array_filter($row['platforms'], 'is_string') === $row['platforms']
        && count(array_intersect(DEVICES, $row['platforms'])) > 0;
}
function ping(array $row, string $region='ir'): ?int {
    $value = $row['pings'][$region] ?? null;
    return is_int($value) && $value >= 0 && $value <= 99999 ? $value : null;
}
function linkFor(array $row, bool $https=false): string {
    return ($https ? 'https://t.me/proxy?' : 'tg://proxy?').http_build_query([
        'server'=>$row['host'],'port'=>$row['port'],'secret'=>$row['secret']
    ], '', '&', PHP_QUERY_RFC3986);
}
function masked(string $host): string {
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $parts = explode('.', $host);
        $parts[2]='•••';
        return implode('.', $parts);
    }
    $parts=explode('.',rtrim($host,'.'));
    return substr($host,0,3).'•••'.(count($parts)>1 ? '.'.end($parts) : '');
}
// Only show the partial first import if no complete snapshot is available.
function visibleCatalog(): array {
    if(is_file(FILE_POOL)) {
        try {
            $result=catalog();
            if($result[0]) return $result;
        } catch(Throwable $e){ error_log('Catalog read failed: '.$e->getMessage()); }
    }
    // The distributed public snapshot never overwrites a working local catalog.
    if(is_file(STARTER)){
        try {
            $result=catalog(STARTER);
            if($result[0]){
                $result[1]['origin']='starter';
                return $result;
            }
        } catch(Throwable $e){ error_log('Starter catalog unavailable'); }
    }
    $progress=pendingSync();
    return indexCatalog(array_values($progress['items']??[]),0);
}

function catalog(string $path=FILE_POOL): array {
    $handle = @fopen($path, 'rb');
    if (!$handle) throw new RuntimeException('Missing catalog');
    $time = fstat($handle)['mtime'];
    $rows = json_decode(stream_get_contents($handle),true,20,JSON_THROW_ON_ERROR);
    fclose($handle);
    if (!is_array($rows)) throw new RuntimeException('Invalid catalog');
    return indexCatalog($rows,$time);
}

function indexCatalog(array $rows, int $time): array {
    if (isset($rows[0]['synced_at']) && is_int($rows[0]['synced_at'])) $time=$rows[0]['synced_at'];
    if($time>time()+300)$time=0;
    $index = [];
    $stats = ['last_update'=>$time,'android'=>0,'ios'=>0,'desktop'=>0,'best'=>null];
    $countries = [];
    $locations=domainCountries();
    $sum = $samples = 0;
    foreach ($rows as $row) {
        if (!validEntry($row) || isset($index[$row['id']])) continue;
        [$cc,$row['cc_source']]=locateEntry($row,$locations);
        $row['cc']=$cc;
        if ($cc) $countries[$cc]=($countries[$cc]??0)+1;
        foreach (DEVICES as $d) if (in_array($d,$row['platforms'],true)) $stats[$d]++;
        $ms = ping($row);
        if ($ms !== null) {
            $sum += $ms;
            $samples++;
            if ($stats['best'] === null || $ms < $stats['best']['ping']) {
                $stats['best']=['id'=>$row['id'],'ping'=>$ms,'tgUrl'=>linkFor($row)];
            }
        }
        $index[$row['id']]=$row;
    }
    $stats['origin']=!$index?'empty':(!$time?'partial':(in_array($rows[0]['via']??'',['github','mirror'],true)?$rows[0]['via']:'direct'));
    $stats['count']=count($index);
    $stats['avg_ir']=$samples ? round($sum/$samples) : null;
    $stats['countries']=count($countries);
    $stats['located']=array_sum($countries);
    $stats['unknown']=$stats['count']-$stats['located'];
    return [$index,$stats,$countries];
}
function selection(array $index, array $names): array {
    $platform = choice('platform', ['all',...DEVICES], 'all');
    $country = choice('country',[...array_keys($names),'unknown'],'');
    $sort = choice('sort',['recommended','ping','likes'],'recommended');
    $saved = null;
    if (isset($_GET['ids'])) {
        $ids = is_string($_GET['ids']) ? $_GET['ids'] : '';
        $saved = array_flip(array_slice(explode(',',$ids),0,200));
    }
    $items = array_values(array_filter($index, static fn($p)=>
        ($platform==='all' || in_array($platform,$p['platforms'],true))
        && ($saved===null || isset($saved[$p['id']]))
    ));
    $regionCounts=[];
    foreach($items as $item){
        $code=$item['cc']?:'unknown';
        $regionCounts[$code]=($regionCounts[$code]??0)+1;
    }
    arsort($regionCounts,SORT_NUMERIC);
    if ($country) $items=array_values(array_filter($items,static fn($p)=>($p['cc']?:'unknown')===$country));
    usort($items,static function($a,$b) use($sort){
        $rank = $sort==='likes' ? (int)($b['likes']??0) <=> (int)($a['likes']??0) : 0;
        return $rank ?: ((ping($a)??PHP_INT_MAX) <=> (ping($b)??PHP_INT_MAX)) ?: ($a['id'] <=> $b['id']);
    });
    // Surface the fastest entry per country in the first row, then resume ping order.
    if ($sort==='recommended' && !$country) {
        $first=[];
        foreach ($items as $i=>$row) {
            if ($row['cc'] && !isset($first[$row['cc']]) && ping($row)!==null) {
                $first[$row['cc']]=$row;
                unset($items[$i]);
                if (count($first)===3) break;
            }
        }
        $items=array_merge(array_values($first),array_values($items));
    }
    $offset=min(count($items),max(0,(int)filter_input(INPUT_GET,'offset',FILTER_VALIDATE_INT)));
    // During a refresh, keep the same number of loaded pages where possible.
    $limit=max(PAGE,min(120,(int)filter_input(INPUT_GET,'limit',FILTER_VALIDATE_INT)));
    $page=array_slice($items,$offset,$limit);
    $next=$offset+count($page);
    $total=count($items);
    return compact('platform','sort','country','regionCounts','page','total','next') + ['done'=>$next>=$total];
}
