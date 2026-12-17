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
try {
    if(getenv('PP_CRON_ONLY')==='1' && !$cli) $status='cached';
    else {
        @set_time_limit($cli?390:28);
        $status=syncNow($cli && in_array('--force',$argv,true));
    }
    echo json_encode(['status'=>$status]).PHP_EOL;
} catch(Throwable $e) {
    error_log('Premium Proxies: '.$e->getMessage());
    http_response_code(503);
    echo '{"status":"failed"}'.PHP_EOL;
    exit(1);
}
