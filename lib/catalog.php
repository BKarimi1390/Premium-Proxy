<?php
declare(strict_types=1);

const PAGE = 12;
const DEVICES = ['android','ios','desktop'];
const LANGS = ['fa'=>'فارسی', 'en'=>'English', 'ru'=>'Русский', 'zh'=>'中文'];
const FILE_POOL = __DIR__.'/../data/proxies.json';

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
function validEntry(mixed $row): bool {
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
function catalog(): array {
    $handle = @fopen(FILE_POOL, 'rb');
    if (!$handle) throw new RuntimeException('Missing catalog');
    $time = fstat($handle)['mtime'];
    $rows = json_decode(stream_get_contents($handle),true,20,JSON_THROW_ON_ERROR);
    fclose($handle);
    if (!is_array($rows)) throw new RuntimeException('Invalid catalog');
    return indexCatalog($rows,$time);
}

function indexCatalog(array $rows, int $time): array {
    if (isset($rows[0]['synced_at']) && is_int($rows[0]['synced_at'])) $time=$rows[0]['synced_at'];
    $index = [];
    $stats = ['last_update'=>$time,'android'=>0,'ios'=>0,'desktop'=>0,'best'=>null];
    $countries = [];
    $names = dictionaries()['en'];
    $sum = $samples = 0;
    foreach ($rows as $row) {
        if (!validEntry($row) || isset($index[$row['id']])) continue;
        $cc = $row['cc'] ?? '';
        $row['cc'] = is_string($cc) && isset($names[$cc]) ? $cc : '';
        if ($row['cc']) $countries[$cc] = true;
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
    $stats['count']=count($index);
    $stats['avg_ir']=$samples ? round($sum/$samples) : null;
    $stats['countries']=count($countries);
    return [$index,$stats,$countries];
}
function selection(array $index, array $names): array {
    $platform = choice('platform', ['all',...DEVICES], 'all');
    $country = choice('country',array_keys($names),'');
    $sort = choice('sort',['recommended','ping','likes'],'recommended');
    $saved = null;
    if (isset($_GET['ids'])) {
        $ids = is_string($_GET['ids']) ? $_GET['ids'] : '';
        $saved = array_flip(array_slice(explode(',',$ids),0,200));
    }
    $items = array_values(array_filter($index, static fn($p)=>
        ($platform==='all' || in_array($platform,$p['platforms'],true))
        && (!$country || $country===$p['cc']) && ($saved===null || isset($saved[$p['id']]))
    ));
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
    $page=array_slice($items,$offset,PAGE);
    $next=$offset+count($page);
    $total=count($items);
    return compact('platform','sort','country','page','total','next') + ['done'=>$next>=$total];
}
