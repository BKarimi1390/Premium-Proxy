<?php
require __DIR__.'/lib/view.php';
header('Content-Type: application/json; charset=utf-8');
if (!$stats['count']) {
    http_response_code(503);
    echo '{"ok":false}';
    exit;
}
$body=['ok'=>true]+$stats;
if (!isset($_GET['stats'])) {
    $body['html']=cards($result['page']);
    unset($result['page']);
    $body+=$result;
    $body['regions']=array_intersect_key($names,$countries);
}
echo json_encode($body,JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
