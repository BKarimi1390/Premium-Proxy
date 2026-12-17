<?php
require_once __DIR__.'/catalog.php';
require_once __DIR__.'/strings.php';
securePage();
$lang = choice('lang',array_keys(LANGS),choice('locale',array_keys(LANGS),'fa'));
$t = strings($lang);
$names = dictionaries()[$lang];
try {
    [$index,$stats,$countries]=catalog();
} catch (Throwable $e) {
    if (is_file(FILE_POOL)) error_log('Catalog unavailable: '.$e->getMessage());
    $index=$countries=[];
    $stats=['count'=>0,'last_update'=>0,'countries'=>0,'best'=>null];
}
$result=selection($index,$names);
function esc($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}
function num($n): string {
    global $lang;
    $s=number_format($n);
    return $lang==='fa' ? strtr($s,array_combine(str_split('0123456789,'),preg_split('//u','۰۱۲۳۴۵۶۷۸۹٬',-1,PREG_SPLIT_NO_EMPTY))) : $s;
}
function icon(string $name):string {
    return '<svg class="icon i-'.$name.'" aria-hidden="true"><use href="assets/icons.svg#i-'.$name.'"/></svg>';
}
function brand():string {
    return '<a href="#home" class="brand" dir="ltr">Premium<span>Proxies</span><img src="assets/mark.svg" width="43" height="43" alt=""></a>';
}
function cards(array $rows):string {
    global $names,$t;
    ob_start();
    foreach($rows as $p):
        $cc=$p['cc'];
        $ms=ping($p);
        $quality=$ms===null?'neutral':($ms<150?'fast':($ms<350?'mid':'slow'));
        $meta=['ping'=>array_map(fn($region)=>[$names[$region],ping($p,$region)],['ir','ru','cn']),
               'devices'=>array_values(array_map(fn($d)=>$t[$d], array_intersect(DEVICES,$p['platforms']))),
               'up'=>(int)($p['likes']??0),'down'=>(int)($p['dislikes']??0)];
?>
<article class="card" data-id="<?= $p['id'] ?>" data-info="<?=esc(json_encode($meta,JSON_UNESCAPED_UNICODE))?>">
    <div class="cardhead">
        <?php if($cc): ?><img src="assets/flags/<?=$cc?>.svg" class="flag" alt=""><?php else: ?><?=icon('globe')?><?php endif ?>
        <h3><?=esc($names[$cc]??$t['unknown'])?></h3>
        <span class="latency <?=$quality?>" dir="ltr" title="<?=esc($t['latency'].' · '.$names['ir'])?>"><?=icon('signal')?><?=$ms??'—'?> ms</span>
        <button data-save aria-pressed="false" aria-label="<?=$t['save']?>" title="<?=$t['save']?>"><?=icon('bookmark')?></button>
    </div>
    <div class="address"><bdi dir="ltr"><?=esc(masked($p['host']))?>:<?=$p['port']?></bdi>
    <button data-detail aria-label="<?=$t['detail']?>" title="<?=$t['detail']?>"><?=icon('info')?></button></div>
    <div class="connect"><a class="btn" rel="nofollow" href="<?=esc(linkFor($p))?>"><?=icon('send')?><?=$t['connect']?></a>
    <button class="btn square" title="<?=$t['copy']?>" aria-label="<?=$t['copy']?>" data-copy="<?=esc(linkFor($p,true))?>"><?=icon('copy')?></button></div>
</article>
<?php endforeach;
    return ob_get_clean();
}
