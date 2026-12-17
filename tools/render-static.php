<?php
// Run only in a clean release staging directory with the public starter installed.
if(PHP_SAPI!=='cli')exit;
$base=getcwd();
if(!is_file($base.'/lib/starter.json') || is_file($base.'/data/proxies.json'))
    throw new RuntimeException('Expected an isolated release with only the public starter');
$lang=$argv[1]??'fa';
if(!in_array($lang,['fa','en','ru','zh'],true))exit(1);
$_GET=['lang'=>$lang];
ob_start();
require $base.'/index.php';
$html=ob_get_clean();
if(!$index || $stats['origin']!=='starter')throw new RuntimeException('No public starter');
$html=str_replace('<html lang=', '<html data-static="1" lang=', $html);
$html=str_replace('<head>', '<head>
<meta name="referrer" content="no-referrer">
<meta http-equiv="Content-Security-Policy" content="default-src \'self\'; connect-src \'self\' https://raw.githubusercontent.com; base-uri \'none\'; object-src \'none\'; form-action \'self\'">', $html);
file_put_contents($base.'/index'.($lang==='fa'?'':'-'.$lang).'.html',$html);
if($lang==='fa')file_put_contents($base.'/assets/catalog.json',json_encode([
    'time'=>$stats['last_update'],'rows'=>array_values($index),'names'=>dictionaries()
],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
