<?php
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    if(isset($_GET['delivery']))require __DIR__.'/lib/delivery.php';
    else require __DIR__.'/lib/refresh.php';
    exit;
}
if(isset($_GET['stats'])){
    // Polling does not need labels, card markup, filters or a full sort.
    require_once __DIR__.'/lib/catalog.php';
    securePage();
    header('Content-Type: application/json; charset=utf-8');
    [, $stats]=visibleCatalog();
    echo json_encode(['ok'=>true,'ready'=>(bool)$stats['count'],'sync'=>syncStatus($stats)]+$stats,JSON_UNESCAPED_SLASHES);
    exit;
}
require __DIR__.'/lib/view.php';
header('Content-Type: application/json; charset=utf-8');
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
