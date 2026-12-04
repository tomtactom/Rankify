<?php
require_once __DIR__.'/inc/bootstrap.php';
require_once __DIR__.'/inc/csrf.php';
require_once __DIR__.'/inc/lang.php';
require_once __DIR__.'/inc/ranking.php';
require_once __DIR__.'/inc/validate.php';
require_once __DIR__.'/inc/reference.php';
header('Cache-Control: no-store, private');
$notice='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();
 if(isset($_POST['clear_history'])){rankifyHistoryCookie([]);unset($_COOKIE['rankify_history']);$notice='Verlauf gelöscht.';}
 if(isset($_POST['clear_session'])){foreach(array_keys($_SESSION) as $k)if(strpos($k,'rankifmy_')===0)unset($_SESSION[$k]);$notice='Vergleichsdaten dieser Sitzung gelöscht.';}
 if(isset($_POST['withdraw'])){try{$token=is_string($_POST['deletion_code']??null)?trim($_POST['deletion_code']):'';$token=$token?:rankifyRefToken();if($token&&rankifyRefDelete($token)){if($token===rankifyRefToken()){rankifyRefCookie(null);unset($_COOKIE['rankify_ref_token'],$_SESSION['rankify_ref_token']);}$notice='Referenzbeiträge zu diesem Schlüssel gelöscht.';}else $notice='Kein gültiger Löschschlüssel.';}catch(Throwable $e){$notice='Löschung fehlgeschlagen. Bitte erneut versuchen oder Kontakt aufnehmen.';}}
 if(isset($_POST['clear_legacy'])){setcookie('rankifmy_demografie','',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);$notice='Alte demografische Browserdaten gelöscht.';}
}
$history=json_decode($_COOKIE['rankify_history']??'[]',true);if(!is_array($history))$history=[];
$robots='noindex,nofollow';include 'navbar.php';
?>
<main class="container py-4"><header class="rf-panel"><p class="rf-kicker">Dein persönlicher Bereich</p><h1>Mein Profil</h1><p>Deine freiwillig gespeicherten Ergebnisse bleiben in diesem Browser. Es gibt kein Benutzerkonto.</p><p><strong><?=count($history)?></strong> gespeicherte Profile</p></header>
<?php if($notice): ?><p class="rf-panel" role="status"><?=htmlspecialchars($notice)?></p><?php endif; ?>
<?php if(!$history): ?><section class="rf-panel"><h2>Noch keine gespeicherten Profile</h2><p>Nach einem Ranking kannst du das Ergebnis hier ablegen.</p><a class="btn btn-primary" href="index.php">Kartensets entdecken</a></section><?php endif; ?>
<div class="rf-profile-grid">
<?php foreach(array_reverse($history,true) as $idx=>$entry): if(!is_array($entry)||!($set=validate_set_path($entry['set']??null))||empty($entry['scores'])||!is_array($entry['scores']))continue;
 $rows=array_map(static function($v){return str_getcsv($v,';');},file(__DIR__.'/data/'.$set));array_shift($rows);$cards=[];foreach($rows as $r)if(count($r)>=3)$cards[$r[0]]=$r[1];
 $scores=array_filter($entry['scores'],'is_numeric');arsort($scores,SORT_NUMERIC);$version=rankifyHistoryVersion($entry);
 ?><article class="rf-panel"><p class="rf-kicker"><?=htmlspecialchars(date('d.m.Y',strtotime($entry['time']??'now')?:time()))?> · <?=htmlspecialchars($entry['mode']??'full')?></p><h2><?=htmlspecialchars(preg_replace('/(_[a-z]{2})?\\.csv$/','',basename($set)))?></h2>
 <ol><?php foreach(array_slice($scores,0,3,true) as $id=>$v): ?><li><?=htmlspecialchars($cards[$id]??(string)$id)?> <strong><?=htmlspecialchars((string)$v.rankifyScoreLabel($version,getLanguage()))?></strong></li><?php endforeach; ?></ol>
 <div class="rf-actions"><?php foreach(['pdf'=>'PDF-Bericht','apa'=>'Text','json'=>'JSON','png'=>'PNG'] as $f=>$label): ?><a class="btn btn-outline-primary btn-sm" href="download.php?index=<?=(int)$idx?>&amp;format=<?=$f?>"><?=$label?></a><?php endforeach; ?></div></article>
<?php endforeach; ?></div>
<section class="rf-panel"><h2>Meine Daten verwalten</h2><form method="post" class="rf-actions"><input type="hidden" name="csrf_token" value="<?=csrf_token()?>"><button name="clear_history" value="1" class="btn btn-outline-danger">Ergebnisverlauf löschen</button><button name="clear_session" value="1" class="btn btn-outline-danger">Sitzungsdaten löschen</button><button name="clear_legacy" value="1" class="btn btn-outline-secondary">Alte demografische Daten löschen</button></form>
<?php if(rankifyRefToken()): ?><details><summary>Meinen Referenz-Löschschlüssel anzeigen</summary><p>Bewahre diesen Schlüssel privat auf. Damit kannst du auch nach einem Browserwechsel deine Beiträge löschen.</p><code style="overflow-wrap:anywhere"><?=htmlspecialchars(rankifyRefToken())?></code></details><?php endif; ?>
<form method="post" class="mt-3"><input type="hidden" name="csrf_token" value="<?=csrf_token()?>"><label for="deletion_code">Referenz-Löschschlüssel (optional, aktueller Browser wird sonst verwendet)</label><input id="deletion_code" name="deletion_code" class="form-control" maxlength="64" autocomplete="off"><button class="btn btn-outline-danger mt-2" name="withdraw" value="1">Einwilligung widerrufen und Beiträge löschen</button></form><p class="mt-3"><a href="privacy.php">Informationen zur Datenverarbeitung</a></p></section>
</main><?php include 'footer.php'; ?></body></html>