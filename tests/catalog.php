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
} catch(RuntimeException) {$caught=true;}
verify($caught,'Reject empty replacement');

verify(!isFresh(0,'auto',1000),'An empty install starts immediately');
verify(isFresh(990,'manual',1000),'Coalesce rapid manual requests');
verify(!isFresh(930,'manual',1000) && isFresh(930,'auto',1000),'Manual refresh before the automatic interval');
verify(!isFresh(400,'auto',1000),'Automatic refresh is due after ten minutes');
verify(!isFresh(999,'force',1000),'CLI can request an immediate update');
$progress=[];
verify(collectPages(fn()=>throw new Exception('no network expected'),[],$progress,0)===null,'Expired request budget');
$progress=[];
try {
    collectPages(fn()=>['done'=>false,'next'=>10,'html'=>$sample],[],$progress,2);
    $caught=false;
} catch(RuntimeException) {$caught=true;}
verify($caught,'Reject inconsistent upstream pagination');
