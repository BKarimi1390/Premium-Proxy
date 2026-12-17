<?php
declare(strict_types=1);
ini_set('display_errors','0');
require_once __DIR__.'/lib/sync.php';
$cli = PHP_SAPI==='cli';
if (!$cli) {
    securePage();
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD']!=='POST' || ($_SERVER['HTTP_X_CATALOG_REFRESH']??'')!=='1'){
        header('Allow: POST');
        http_response_code(405);
        exit('{"status":"method"}');
    }
}
$mode=$cli ? (in_array('--force',$argv,true)?'force':'auto')
           : (($_GET['mode']??'')==='auto'?'auto':'manual');
try {
    if(getenv('PP_CRON_ONLY')==='1' && !$cli) $status='cron_only';
    else {
        @set_time_limit($cli?390:28);
        $status=syncNow($mode);
    }
} catch(Throwable $e) {
    error_log('Premium Proxies: '.$e->getMessage());
    http_response_code(503);
    $status='failed';
}
clearstatcache();
[, $stats]=visibleCatalog();
$sync=syncStatus($stats);
if (!$cli && $sync['retry_after']) header('Retry-After: '.$sync['retry_after']);
echo json_encode([
    'status'=>$status, 'last_update'=>$stats['last_update'],
    'count'=>$stats['count'], 'sync'=>$sync
]).PHP_EOL;
if($status==='failed') exit(1);
