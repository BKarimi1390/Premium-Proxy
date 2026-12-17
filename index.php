<?php
// Some hosts force index.php ahead of DirectoryIndex. Keep the public
// snapshot available if this interpreter cannot load the dynamic view.
try {
    require __DIR__.'/lib/view.php';
} catch (Throwable $problem) {
    if (PHP_SAPI==='cli' || !is_file(__DIR__.'/index.html')) throw $problem;
    error_log('Premium Proxies: view initialization failed');
    http_response_code(200);
    readfile(__DIR__.'/index.html');
    exit;
}
?>
<!doctype html>
<html lang="<?=$lang?>" dir="<?=$lang==='fa'?'rtl':'ltr'?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=$t['line1'].' '.$t['line2']?> | Premium Proxies</title>
<meta name="description" content="<?=esc($t['intro'])?>">
<meta name="theme-color" content="#1653f4">
<meta name="apple-mobile-web-app-title" content="Premium Proxies">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="mobile-web-app-capable" content="yes">
<link rel="icon" type="image/svg+xml" href="assets/mark.svg">
<link rel="apple-touch-icon" sizes="120x120" href="assets/icons/icon-120.png">
<link rel="apple-touch-icon" sizes="152x152" href="assets/icons/icon-152.png">
<link rel="apple-touch-icon" sizes="167x167" href="assets/icons/icon-167.png">
<link rel="apple-touch-icon" sizes="180x180" href="apple-touch-icon.png">
<link rel="manifest" href="manifest.webmanifest">
<link rel="preload" as="font" href="assets/<?=$lang==='fa'?'fa':'en'?>.woff2" crossorigin>
<script src="assets/theme.js?v=18.3"></script>
<link rel="stylesheet" href="assets/site.css?v=18.3">
<link rel="stylesheet" href="assets/motion.css?v=18.3">
<script src="assets/standby.js?v=18.3" defer></script>
<script src="assets/site.js?v=18.3" defer></script>
<script src="assets/motion.js?v=18.3" defer></script>
<script src="assets/flight.js?v=18.3" defer></script>
<link rel="stylesheet" href="assets/regions.css?v=18.3">
<script src="assets/regions.js?v=18.3" defer></script>
</head>
<body id="home" data-text="<?=esc(json_encode($t,JSON_UNESCAPED_UNICODE))?>">
<header>
<div class="wrap bar">
    <?=brand()?>
    <nav id="nav"><?php foreach(['home'=>'home','list'=>'proxies','guide'=>'guide','faq'=>'faq'] as $key=>$label): ?><a href="#<?=$key?>" <?=$key==='home'?'class="active"':''?>><?=$t[$label]?></a><?php endforeach ?></nav>
    <div class="tools">
        <button id="saved" class="btn square" aria-pressed="false" aria-label="<?=$t['saved']?>" title="<?=$t['saved']?>"><?=icon('bookmark')?></button>
        <button id="theme" class="btn square" aria-label="<?=$t['theme']?>" title="<?=$t['theme']?>"><?=icon('moon').icon('sun')?></button>
        <label class="picker language"><?=icon('globe')?><span><?=LANGS[$lang]?></span><?=icon('chevron-down')?><select aria-label="Language" id="language"><?php foreach(LANGS as $k=>$label): ?><option value="<?=$k?>" <?=$k===$lang?'selected':''?>><?=$label?></option><?php endforeach ?></select></label>
        <button id="menu" class="btn square" aria-controls="nav" aria-expanded="false" aria-label="Menu"><?=icon('menu')?></button>
    </div>
</div>
</header>
<main>
<div class="sky">
<section class="wrap hero">
    <div class="copy">
        <span class="status <?=!$stats["count"]?"off":""?>" id="status" role="status"><i></i><span><?=$stats['count']?($sync['stale']?$t['savedData']:$t['online']):$t['offline']?></span></span>
        <h1><?=$t['line1']?><br><span><?=$t['line2']?></span></h1>
        <p><?=$t['intro']?></p>
        <div class="actions">
            <a class="btn primary" id="best" rel="nofollow" <?=$stats['best']?'href="'.esc($stats['best']['tgUrl']).'"':'hidden'?>><?=icon('zap')?><?=$t['quick']?></a>
            <a class="btn" href="#list"><?=$t['list']?><?=icon('arrow-down')?></a>
        </div>
    </div>
    <div class="art">
        <div class="scene" aria-hidden="true">
            <img src="assets/sky.webp" alt="" width="1536" height="1024" fetchpriority="high">
            <canvas id="flight" width="1536" height="1024"></canvas>
        </div>
        <button type="button" id="motion" hidden aria-label="<?=$t['pauseMotion']?>">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                <path class="pause-icon" stroke-width="3.5" d="M8 5v14m8-14v14"/>
                <path class="play-icon" fill="currentColor" d="M6 4.5v15L19 12Z"/>
            </svg>
        </button>
    </div>
</section>
</div>
<div class="wrap stats">
    <?php foreach(['total'=>['server',num($stats['count'])],'nations'=>['earth',num($stats['countries'])],'ping'=>['activity',isset($stats['best']['ping'])?num($stats['best']['ping']).' <small>ms</small>':'—'],'updated'=>['clock-3','—']] as $id=>[$svg,$value]): ?>
    <div class="stat"><span class="stat-icon"><?=icon($svg)?></span><div><span><?=$t[$id]?></span><strong id="<?=$id?>" <?=$id==='ping'?'dir="ltr"':''?> <?=$id==='updated'?'data-time="'.$stats['last_update'].'"':''?>><?=$value?></strong></div></div>
    <?php endforeach ?>
</div>
<section class="wrap directory" id="list">
    <div class="title">
        <h2><span id="heading"><?=$t['list']?></span> <span id="count"><?=num($result['total'])?></span></h2>
        <button id="refresh" class="btn" aria-label="<?=$t['refresh']?>"><?=icon('refresh-cw')?><span><?=$t['refresh']?></span></button>
    </div>
    <div id="sync-info" data-origin="<?=esc($sync['catalog'])?>">
        <span id="sync-source"></span>
        <time id="sync-time" dir="auto"></time>
        <progress id="sync-progress" aria-label="<?=esc($t['syncing'])?>" hidden></progress>
    </div>
    <p id="sync-note" role="status" hidden></p>
    <div class="filters">
        <div id="devices"><?php foreach(['all'=>'layers','android'=>'android','ios'=>'apple','desktop'=>'monitor'] as $key=>$svg): ?>
        <button data-device="<?=$key?>" aria-pressed="<?=$key===$result['platform']?'true':'false'?>"><?=icon($svg)?><?=$t[$key]?></button>
        <?php endforeach ?></div>
        <div class="selectors">
        <button id="openCountries" class="picker" hidden aria-haspopup="dialog" aria-controls="countriesDialog">
          <?=icon('globe')?><span><?=$t['chooseCountry']?></span><?=icon('chevron-down')?>
        </button>
        <?php foreach(['country'=>['globe',[''=>$t['country']]+$regionLabels],'sort'=>['arrow-down-wide-narrow',['recommended'=>$t['recommended'],'ping'=>$t['ping'],'likes'=>$t['likes']]]] as $key=>[$svg,$values]): ?>
        <label class="picker"><?=icon($svg)?><span><?=esc($values[$result[$key]]??reset($values))?></span><?=icon('chevron-down')?>
        <select id="<?=$key?>" aria-label="<?=$key==='country'?$t['country']:$t['recommended']?>"><?php foreach($values as $v=>$label): ?><option value="<?=$v?>" <?=$v===$result[$key]?'selected':''?>><?=esc($label)?></option><?php endforeach ?></select></label>
        <?php endforeach ?>
        </div>
    </div>
    <div id="countryBar" role="group" aria-label="<?=$t['chooseCountry']?>" data-counts="<?=esc(json_encode($result['regionCounts']))?>" hidden></div>
    <div class="grid" id="cards" data-size="<?=$stats['count']?>" data-next="<?=$result['next']?>"><?=cards($result['page'])?></div>
    <div id="empty" <?=$result['total']?'hidden':''?>><?=icon('search')?><p><?=$stats['count']?$t['empty']:(getenv('PP_CRON_ONLY')==='1'?$t['offline']:$t['setup'])?></p><button class="btn" id="reset" <?=$stats['count']?'':'hidden'?>><?=$t['reset']?></button></div>
    <button class="btn" id="more" <?=$result['done']?'hidden':''?>><?=$t['more']?><?=icon('chevron-down')?></button>
</section>
<section class="wrap lower" id="guide">
    <h2><?=$t['guide']?></h2>
    <div class="grid"><?php foreach([1=>'sliders-horizontal',2=>'send',3=>'circle-check'] as $i=>$svg): ?>
        <div class="step"><span class="stat-icon"><?=icon($svg)?></span><h3><?=num($i)?>. <?=$t['step'.$i]?></h3><p><?=$t['hint'.$i]?></p></div>
    <?php endforeach ?></div>
</section>
<section class="wrap lower" id="faq">
    <h2><?=$t['faq']?></h2>
    <div><?php foreach(range(1,4) as $i): ?><details><summary><?=$t['q'.$i]?><?=icon('chevron-down')?></summary><p><?=$t['a'.$i]?></p></details><?php endforeach ?></div>
</section>
</main>
<footer><div class="wrap"><?=brand()?><span><?=$t['credit']?><a href="https://db-ip.com/" target="_blank" rel="noopener noreferrer" dir="ltr" class="attribution">IP Geolocation by DB-IP</a></span><a class="btn square" href="#home" aria-label="<?=$t['home']?>"><?=icon('arrow-up')?></a></div></footer>
<dialog id="countriesDialog" aria-labelledby="regionTitle">
    <div class="title">
        <h2 id="regionTitle"><?=$t['chooseCountry']?> <small id="regionCount"></small></h2>
        <button type="button" class="square" id="countryClose" aria-label="<?=$t['close']?>"><?=icon('x')?></button>
    </div>
    <label class="regionSearch"><?=icon('search')?><input id="regionQuery" type="search" dir="auto" autocomplete="off" placeholder="<?=esc($t['countrySearch'])?>" aria-label="<?=esc($t['countrySearch'])?>"></label>
    <div id="regionOptions" role="group" aria-labelledby="regionTitle"></div>
    <p id="noRegions" role="status" hidden><?=$t['noCountry']?></p>
    <small><?=$t['locationNote']?></small>
</dialog>
<dialog id="details" aria-labelledby="modalName">
    <div class="title"><h2 id="modalName"></h2><button aria-label="<?=$t['close']?>" id="close"><?=icon('x')?></button></div>
    <div id="countryOrigin"></div><p id="support"></p><h3><?=$t['latency']?></h3><div id="pings"></div>
    <div class="rate"><?php foreach(['up','down'] as $vote): ?><button class="btn" aria-label="<?=$t[$vote]?>" data-vote="<?=$vote?>"><?=icon('thumbs-'.$vote)?><span></span></button><?php endforeach ?></div>
    <small><?=$t['local']?></small>
</dialog>
<div id="toast" role="status" hidden></div>
</body></html>
