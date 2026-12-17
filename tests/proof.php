<?php
if(PHP_SAPI!=='cli'){ http_response_code(404); exit; }
require_once __DIR__.'/../lib/proof.php';
function url64(string $s):string{return rtrim(strtr(base64_encode($s),'+/','-_'),'=');}
$key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
$rsa=openssl_pkey_get_details($key)['rsa'];
$keys=[['kid'=>'test','kty'=>'RSA','n'=>url64($rsa['n']),'e'=>url64($rsa['e'])]];
$body='[{"test":true}]';
$claims=[
    'iss'=>'https://token.actions.githubusercontent.com',
    'aud'=>DELIVERY_URL.'#'.hash('sha256',$body),
    'repository'=>REPO_NAME,'repository_id'=>'1340415865','repository_owner_id'=>'292703579',
    'ref'=>'refs/heads/main','event_name'=>'schedule',
    'workflow_ref'=>REPO_NAME.'/.github/workflows/refresh.yml@refs/heads/main',
    'iat'=>time(),'nbf'=>time()-10,'exp'=>time()+300
];
$sign=static function($c)use($key){
    $payload=url64('{"kid":"test","alg":"RS256"}').'.'.url64(json_encode($c));
    openssl_sign($payload,$signature,$key,OPENSSL_ALGO_SHA256);
    return $payload.'.'.url64($signature);
};
$proof=$sign($claims);
if(!verifyDelivery($proof,$body,$keys) || verifyDelivery($proof,$body.' ',$keys) ||
    verifyDelivery('bad',$body,$keys) || verifyDelivery($proof,$body,[]))throw new RuntimeException('Invalid proof handling');
foreach(['ref'=>'other','repository_id'=>'123','workflow_ref'=>'other','event_name'=>'pull_request','exp'=>time()-1,'iss'=>'other'] as $name=>$value){
    if(verifyDelivery($sign([$name=>$value]+$claims),$body,$keys))throw new RuntimeException('Invalid claim accepted');
}
echo "PASS  Signed delivery, body binding, expiry and workflow identity\n";
