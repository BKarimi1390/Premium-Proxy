<?php
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    if(isset($_GET['delivery']))require __DIR__.'/lib/delivery.php';
    else require __DIR__.'/lib/refresh.php';
    exit;
}
require __DIR__.'/lib/view.php';
header('Content-Type: application/json; charset=utf-8');
if (isset($_GET['stats'])) {
    // Bootstrap and recovery must be discoverable even before the first import.
    echo json_encode(['ok'=>true,'ready'=>(bool)$stats['count'],'sync'=>$sync]+$stats,JSON_UNESCAPED_SLASHES);
    exit;
}
if (!$stats['count']) {
    http_response_code(503);
    echo json_encode(['ok'=>false,'sync'=>$sync]);
    exit;
}
$body=['ok'=>true,'sync'=>$sync]+$stats;
$body['html']=cards($result['page']);
unset($result['page']);
$body+=$result;
$body['regions']=$regionLabels;
echo json_encode($body,JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
