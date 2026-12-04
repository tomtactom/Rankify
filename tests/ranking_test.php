<?php
require_once __DIR__ . '/../inc/ranking.php';
function check($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
function vote($i, $j, $v) { return ['id1'=>$i, 'id2'=>$j, 'bewertung'=>$v]; }
$ids = ['a','b','c'];
$answers = [vote('a','b',1), vote('b','c',2), vote('c','a',4)];
check(rankifyScores($ids,$answers,'punkte') === ['a'=>4,'b'=>1,'c'=>0], 'legacy points');
$bt = rankifyScores($ids,$answers,'bradleyterry');
$th = rankifyScores($ids,$answers,'thurstone');
check($bt !== $th, 'different links');
foreach (['bradleyterry','thurstone'] as $method) {
    $s = rankifyScores($ids,$answers,$method);
    check(array_keys($s) === $ids, 'correct ordering');
    check(abs(array_sum($s)/3 - 50) < 0.01, 'mean 50');
    check(rankifyScores($ids,[vote('b','a',4),vote('c','b',3),vote('a','c',1)],$method) === $s, 'orientation invariant');
    check(rankifyScores($ids,[],$method) === ['a'=>50.0,'b'=>50.0,'c'=>50.0], 'no evidence');
    $strong = rankifyScores(['a','b'],[vote('a','b',1)],$method);
    $weak = rankifyScores(['a','b'],[vote('a','b',2)],$method);
    check($strong['a'] > $weak['a'] && $weak['a'] > 50, 'preference intensity');
    $tie = rankifyScores(['a','b'],[vote('a','b',1),vote('b','a',1)],$method);
    check($tie['a'] === 50.0 && $tie['b'] === 50.0, 'balanced evidence');
    check(rankifyScores($ids,array_merge($answers,[vote('unknown','a',1),vote('a','a',1),vote('a','b',9)]),$method) === $s, 'invalid observations ignored');
    $large = range(1,73); $votes = [];
    foreach ($large as $i) foreach ($large as $j) if ($i < $j) $votes[] = vote($i,$j,1);
    $result = rankifyScores($large,$votes,$method);
    check(array_key_first($result) === 1 && array_key_last($result) === 73, '73-item complete ranking');
    check(min($result) >= 0 && max($result) <= 100, 'bounded finite scores');
}
check(rankifyNormPath('bradleyterry/test_de.csv','ordinal-v1') !== rankifyNormPath('bradleyterry/test_de.csv','points-v1'), 'legacy norm isolation');
echo "All ranking checks passed.\n";
