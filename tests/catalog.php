<?php
if(PHP_SAPI!=='cli'){ http_response_code(404); exit; }
require_once __DIR__.'/../lib/sync.php';
function verify(bool $ok, string $test): void {
    if(!$ok) throw new RuntimeException($test);
    echo "PASS  $test\n";
}
// A clean checkout must pass without network access or live connection data.
$example=['id'=>1,'host'=>'one.example.org','port'=>443,'secret'=>'example',
          'platforms'=>DEVICES,'pings'=>['ir'=>90],'cc'=>'ca'];
$second=array_replace($example,['id'=>2,'host'=>'two.example.org','platforms'=>['android'],
                               'pings'=>['ir'=>30],'cc'=>'de']);
[$pool,$stats,$cc]=indexCatalog([$example,$second,$example,array_replace($example,['id'=>3,'port'=>0])],123);
verify(count($pool)===2 && $stats['ios']===1 && $stats['best']['id']===2,'Validation and deduplication');
verify($stats['count']===count($pool) && count($pool)>0,'Catalog counts');
verify($stats['countries']===count($cc),'Regions');
$names=dictionaries()['fa'];
$_GET=['sort'=>'ping'];
$first=selection($pool,$names);
verify(ping($first['page'][0])===($stats['best']['ping']??null),'Fastest first');
$_GET=['platform'=>'ios'];
verify(selection($pool,$names)['total']===$stats['ios'],'Device');
$_GET=['ids'=>(string)array_key_first($pool)];
verify(selection($pool,$names)['total']===1,'Saved list');
$_GET=['ids'=>''];
verify(selection($pool,$names)['total']===0,'Empty favorites');
$sample='<article data-card data-id="5"><span class="flag">🇨🇦</span><a href="tg://proxy?server=node.example.org&amp;port=443&amp;secret=1234" title="🇮🇷 53 · 🇷🇺 28 · 🇨🇳 92 ms"></a></article>';
$progress=[];
$rows=collectPages(fn()=>['done'=>true,'html'=>$sample],[],$progress,5);
verify($rows[0]['cc']==='ca' && ping($rows[0])===53,'Source format');
$partial=['items'=>[5=>$rows[0]],'page'=>1,'offset'=>1];
$two=collectPages(fn($n)=>['done'=>true,'html'=>str_replace('id="5"','id="'.(5+$n).'"',$sample)],[],$partial,5);
verify(count($two)===2 && $two[1]['id']===6,'Checkpoint resume');
try {
    $partial=[];
    collectPages(fn()=>['done'=>true,'html'=>''],[],$partial,5);
    $caught=false;
} catch(RuntimeException $e) {$caught=true;}
verify($caught,'Reject empty replacement');

verify(!isFresh(0,'auto',1000),'An empty install starts immediately');
verify(isFresh(990,'manual',1000),'Coalesce rapid manual requests');
verify(!isFresh(930,'manual',1000) && isFresh(930,'auto',1000),'Manual refresh before the automatic interval');
verify(!isFresh(700,'auto',1000),'Automatic refresh is due after five minutes');
verify(!isFresh(999,'force',1000),'CLI can request an immediate update');
$progress=[];
verify(collectPages(function(){throw new Exception('no network expected');},[],$progress,0)===null,'Expired request budget');
$progress=[];
try {
    collectPages(fn()=>['done'=>false,'next'=>10,'html'=>$sample],[],$progress,2);
    $caught=false;
} catch(RuntimeException $e) {$caught=true;}
verify($caught,'Reject inconsistent upstream pagination');

verify(addressCountry('5.160.0.1')==='ir' && addressCountry('8.8.8.8')==='us','IPv4 country ranges');
verify(addressCountry('2001:4860:4860::8888')!=='' && addressCountry('::ffff:5.160.0.1')==='ir','IPv6 and mapped IPv4');
verify(addressCountry('127.0.0.1')==='' && addressCountry('::1')==='' && addressCountry('10.0.0.1')==='','Private IPs stay unknown');
verify(!publicHostname('localhost') && !publicHostname('test.local') && publicHostname('one.example.org'),'Public DNS names only');
verify(dnsCountry([['type'=>1,'data'=>'5.160.0.1'],['type'=>1,'data'=>'8.8.8.8']])==='','Ambiguous DNS');
verify(dnsCountry([['type'=>5,'data'=>'example.org'],['type'=>28,'data'=>'::ffff:5.160.0.1']])==='ir','IPv6-only answer');
$host=['host'=>'Example.DE.','cc'=>''];
$key=hash('sha256','example.de');
verify(locateEntry($host,[])===['','unknown'],'No location from a country suffix alone');
verify(locateEntry($host,[$key=>['cc'=>'ir','at'=>time()]])===['ir','dns'],'Cached normalized hostname');
verify(locateEntry($host,[$key=>['cc'=>'ir','at'=>time()-GEO_MAX_AGE-60]])===['','unknown'],'Expired domain data');
verify(locateEntry(['host'=>'5.160.0.1','cc'=>'fr'],[])===['fr','source'],'Source takes precedence');
$third=array_replace($example,['id'=>3,'host'=>'5.160.0.1','cc'=>'']);
$fourth=array_replace($example,['id'=>4,'host'=>'unassigned.invalid','cc'=>'']);
[$pool,$stats]=indexCatalog([$example,$second,$third,$fourth],123);
verify($stats['located']===3 && $stats['unknown']===1 && $stats['countries']===3,'Coverage counters');
$_GET=['country'=>'ir','platform'=>'ios'];
$result=selection($pool,$names);
verify($result['total']===1 && $result['page'][0]['id']===3 && $result['regionCounts']===['ca'=>1,'ir'=>1,'unknown'=>1],'Country filter and device counts');
$_GET=['country'=>'unknown','ids'=>'3,4'];
$result=selection($pool,$names);
verify($result['total']===1 && $result['page'][0]['id']===4 && array_sum($result['regionCounts'])===2,'Saved and unknown filters');
verify(strpos(file_get_contents(__DIR__.'/../assets/flags/ir.svg'),'lion_and_sun')!==false,'Local Iranian flag');

$bootstrap=syncStatus(['origin'=>'starter','last_update'=>time()]);
verify($bootstrap['version']===18 && $bootstrap['stale'] && $bootstrap['catalog']==='starter','Offline list never reported as a successful sync');
verify(in_array($bootstrap['https'],['curl','streams','none'],true),'Detect available HTTPS transports');
[, $remote]=indexCatalog([['synced_at'=>time(),'via'=>'github']+$example],0);
verify($remote['origin']==='github' && !syncStatus($remote)['stale'],'Recognize a recent signed catalog');
if(is_file(STARTER)){
    [$initial,$state]=catalog(STARTER);
    verify(count($initial)>0 && $state['last_update']>0,'Installed snapshot is readable');
}
$mirrorRows=[['synced_at'=>10000]+$example,$second];
$raw=json_encode($mirrorRows);
verify(count(checkedMirror($raw,0,2,10010))===2,'Accept fresh public mirror');
verify(!checkedMirror($raw,10001,2,10010) && !checkedMirror($raw,0,2,20000),'Reject old mirror and rollback');
verify(!checkedMirror($raw,0,5,10010) && !checkedMirror('[]',0,0,10010),'Reject short mirror');
verify(!checkedMirror(json_encode([$mirrorRows[0],$mirrorRows[0]]),0,1,10010),'Reject duplicate records');

verify(isFresh(701,'auto',1000) && !isFresh(700,'auto',1000),'Five-minute automatic boundary');
verify(isFresh(971,'manual',1000) && !isFresh(970,'manual',1000),'Thirty-second manual boundary');
$pending=[];
$paused=collectPages(function(){throw new TemporaryFailure('provider timeout');},[],$pending,8);
verify($paused===null && $pending['transient']===1,'First transport interruption yields without replacing data');
$pending['requested']=0;
$retried=collectPages(fn()=>['done'=>true,'html'=>$sample],[],$pending,8);
verify(count($retried)===1 && !isset($pending['transient']),'Resume a transient failure at the same offset');
$pending=['items'=>[5=>$rows[0]],'page'=>1,'offset'=>1];
try{
    collectPages(fn()=>['done'=>true,'html'=>$sample],[],$pending,8);
    $caught=false;
}catch(RuntimeException $e){$caught=true;}
verify($caught,'Reject a repeated provider page');
verify(!checkedMirror($raw,0,3,10010),'Reject mirror with more than a quarter missing');
$progress=[];
$oneBad=collectPages(fn()=>['done'=>true,'html'=>$sample.'<article data-card data-id="7">broken</article>'],[],$progress,4);
verify(count($oneBad)===1 && $progress['skipped']===1,'Isolate one invalid link without losing a healthy page');
$progress=[];
try{
    collectPages(fn()=>['done'=>true,'html'=>$sample.str_repeat('<article data-card>broken</article>',2)],[],$progress,4);
    $caught=false;
}catch(RuntimeException $e){$caught=true;}
verify($caught,'Reject pages with several invalid records');
