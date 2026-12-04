<?php
require_once __DIR__.'/config.php';
const RANKIFY_REF_MIN = 100;
const RANKIFY_REF_TTL = 63072000;
function rankifyRefDb() {
    static $db;
    if ($db) return $db;
    $db = new PDO('sqlite:'.__DIR__.'/../data/reference-v2.sqlite', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec('PRAGMA busy_timeout=5000');
    $db->exec('CREATE TABLE IF NOT EXISTS contributions (cohort TEXT NOT NULL, participant TEXT NOT NULL, scores TEXT NOT NULL, created INTEGER NOT NULL, PRIMARY KEY(cohort,participant))');
    $db->exec('CREATE INDEX IF NOT EXISTS ref_created ON contributions(created)');
    $q=$db->prepare('DELETE FROM contributions WHERE created < ?'); $q->execute([time()-RANKIFY_REF_TTL]);
    return $db;
}
function rankifyRefCohort($set,$version,$mode,$cards) {
    return hash('sha256',json_encode([$set,$version,$mode,$cards],JSON_UNESCAPED_UNICODE));
}
function rankifyRefToken() {
    $v=$_COOKIE['rankify_ref_token']??'';
    return is_string($v) && preg_match('/^[a-f0-9]{64}$/D',$v) ? $v : null;
}
function rankifyRefCookie($token) {
    setcookie('rankify_ref_token',$token??'', ['expires'=>$token===null?time()-3600:time()+RANKIFY_REF_TTL,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
}
function rankifyRefSave($cohort,$scores,$token) {
    $q=rankifyRefDb()->prepare('INSERT OR IGNORE INTO contributions(cohort,participant,scores,created) VALUES(?,?,?,?)');
    $q->execute([$cohort,hash('sha256',$token),json_encode($scores,JSON_THROW_ON_ERROR),time()]);
    return $q->rowCount()===1;
}
function rankifyRefDelete($token) {
    if (!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)) return false;
    $q=rankifyRefDb()->prepare('DELETE FROM contributions WHERE participant=?');
    $q->execute([hash('sha256',$token)]); return true;
}
function rankifyRefStatistics(array $rows,array $scores,$min=RANKIFY_REF_MIN) {
    $columns=array_fill_keys(array_keys($scores),[]);
    foreach ($rows as $row) {
        if (!is_array($row)||count($row)!==count($scores)) continue;
        foreach ($scores as $id=>$v) if(!isset($row[$id])||!is_numeric($row[$id])||!is_finite((float)$row[$id])) continue 2;
        foreach ($scores as $id=>$v) $columns[$id][]=(float)$row[$id];
    }
    $n=count(reset($columns)?:[]);
    if($n<$min) return ['n'=>$n,'items'=>[]];
    $items=[];
    foreach($columns as $id=>$values) {
        $mean=array_sum($values)/$n; $ss=0.; $less=0; $ties=0; $x=(float)$scores[$id];
        foreach($values as $v) { $ss+=($v-$mean)**2; if(abs($v-$x)<0.000001) $ties++; elseif($v<$x) $less++; }
        $items[$id]=['mean'=>$mean,'sd'=>$n>1?sqrt($ss/($n-1)):null,'percentile'=>100*($less+0.5*$ties)/$n];
    }
    return ['n'=>$n,'items'=>$items];
}
function rankifyRefFetch($cohort,$scores,$token=null) {
    $q=rankifyRefDb()->prepare('SELECT scores FROM contributions WHERE cohort=? AND participant<>?');
    $q->execute([$cohort,$token?hash('sha256',$token):'']);
    $rows=[]; while(($value=$q->fetchColumn())!==false) $rows[]=json_decode($value,true);
    return rankifyRefStatistics($rows,$scores);
}
function rankifyRefEnabled() {
    $enabled=getenv('RANKIFY_REFERENCE_ENABLED');
    if($enabled!==false)return $enabled==='1';
    $REFERENCE_ENABLED=false;
    $path=__DIR__.'/../settings.php';
    if(is_file($path))require $path;
    return $REFERENCE_ENABLED===true;
}
function rankifyHistoryCookie(array $history) {
    if($history && strlen(rawurlencode(json_encode([end($history)])))>3500)return 0;
    $history=array_slice($history,-10);
    while(count($history)>0 && strlen(rawurlencode(json_encode($history)))>3500) array_shift($history);
    setcookie('rankify_history',json_encode($history),['expires'=>count($history)?time()+31536000:time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    return count($history);
}
