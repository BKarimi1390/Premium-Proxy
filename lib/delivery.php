<?php
declare(strict_types=1);
require_once __DIR__.'/sync.php';
require_once __DIR__.'/proof.php';
securePage();
header('Content-Type: application/json; charset=utf-8');
function finishDelivery(int $code,string $status):never {
    http_response_code($code);
    exit(json_encode(['status'=>$status]));
}
if(strtolower($_SERVER['HTTP_HOST']??'')!=='matora.ir' || getenv('PP_DISABLE_DELIVERY')==='1'
    || getenv('PP_CRON_ONLY')==='1')finishDelivery(403,'disabled');
$proof=$_SERVER['HTTP_X_CATALOG_PROOF']??'';
if(!$proof || !function_exists('openssl_verify'))finishDelivery(403,'proof');
if((int)($_SERVER['CONTENT_LENGTH']??0)>2000000)finishDelivery(413,'limit');
$body=(string)file_get_contents('php://input',false,null,0,2000001);
if(!$body || strlen($body)>2000000 || !verifyDelivery($proof,$body,githubKeys()))finishDelivery(403,'proof');
$items=json_decode($body,true,16);
if(!is_array($items) || !array_is_list($items) || !$items || count($items)>5000)finishDelivery(422,'invalid');
$stamp=$items[0]['synced_at']??0;
if(!is_int($stamp) || $stamp<time()-600 || $stamp>time()+30)finishDelivery(422,'time');
$seen=[];
foreach($items as $row){
    if(!validEntry($row) || isset($seen[$row['id']]))finishDelivery(422,'invalid');
    $seen[$row['id']]=true;
}
$lock=@fopen(dirname(FILE_POOL).'/sync.lock','c+');
if(!$lock)finishDelivery(503,'storage');
if(!flock($lock,LOCK_EX|LOCK_NB))finishDelivery(409,'busy');
try{
    try{[, $stats]=catalog();}catch(Throwable $e){$stats=[];}
    if(($stats['last_update']??0)>=$stamp)finishDelivery(200,'cached');
    if(count($items)<($stats['count']??0)*.5)finishDelivery(422,'drop');
    $items[0]['via']='github';
    saveCatalog($items,FILE_POOL);
    if(is_file(CHECKPOINT))@unlink(CHECKPOINT);
    if(is_file(COOLDOWN))@unlink(COOLDOWN);
}catch(Throwable $e){finishDelivery(503,'storage');}
finally{flock($lock,LOCK_UN);fclose($lock);}
finishDelivery(200,'updated');
