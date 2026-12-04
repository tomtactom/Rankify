<?php
require_once __DIR__.'/../inc/adaptive.php';
function ac($condition,$name){if(!$condition)throw new RuntimeException($name);}
$ids=range(1,73);
ac(rankifyAdaptiveBudget(73,'balanced')===365,'balanced budget');
ac(rankifyAdaptiveBudget(73,'quick')===146,'quick budget');
ac(rankifyAdaptiveBudget(73,'precise')===730,'detailed budget');
ac(rankifyAdaptiveBudget(2,'top10')===1,'small set');
$cycle=rankifyAdaptiveInitial($ids,365,false);
$degree=array_fill_keys($ids,0);
foreach($cycle as [$i,$j]){$degree[$i]++;$degree[$j]++;}
ac(min($degree)===2&&max($degree)===2,'balanced connected cycle');
$small=range(1,8);$answers=[];
foreach(rankifyAdaptiveInitial($small,28,false) as [$i,$j]){
    $answers[]=['id1'=>$i,'id2'=>$j,'bewertung'=>$i<$j?2:3];
}
$seen=[];foreach($answers as $a)$seen[min($a['id1'],$a['id2']).':'.max($a['id1'],$a['id2'])]=true;
while(count($answers)<rankifyAdaptiveBudget(8,'balanced')){
    $fit=rankifyAdaptiveFit($small,$answers);
    [$i,$j]=rankifyAdaptiveNext($small,$fit,'balanced');
    $key=min($i,$j).':'.max($i,$j);
    ac(!isset($seen[$key]),'no duplicate pair');
    $seen[$key]=true;$answers[]=['id1'=>$i,'id2'=>$j,'bewertung'=>$i<$j?2:3];
}
$summary=rankifyAdaptiveSummary($small,$answers,100);
ac(array_keys($summary['scores'])===$small,'deterministic complete ordering');
ac(abs(array_sum($summary['scores'])/8-50)<.01,'mean 50');
foreach($summary['rank_intervals'] as $interval)ac($interval['low']>=1&&$interval['high']<=8&&$interval['low']<=$interval['high'],'valid rank bounds');
ac(rankifyAdaptiveNext($small,rankifyAdaptiveFit($small,$answers))===null,'exhausted pairs');
ac(rankifySessionKey('a','balanced')!==rankifySessionKey('a','full'),'session isolation');
ac(rankifyNormPath('a',rankifyAdaptiveVersion('balanced'))!==rankifyNormPath('a','binary-v1'),'norm isolation');
echo "Adaptive regression checks passed.\n";
