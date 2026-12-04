<?php
require_once __DIR__.'/../inc/reference.php';
function check($b,$msg){if(!$b)throw new RuntimeException($msg);}
$rows=[['a'=>10,'b'=>90],['a'=>20,'b'=>80],['a'=>20,'b'=>80],['a'=>30,'b'=>70],['a'=>50],['a'=>'x','b'=>0]];
$r=rankifyRefStatistics($rows,['a'=>20,'b'=>80],4);
check($r['n']===4,'valid complete records');
check(abs($r['items']['a']['percentile']-50)<1e-8,'midrank');
check(abs($r['items']['a']['mean']-20)<1e-8,'mean');
check(abs($r['items']['a']['sd']-sqrt(200/3))<1e-8,'sample sd');
check(rankifyRefStatistics($rows,['a'=>20,'b'=>80],5)['items']===[],'minimum n');
check(rankifyRefCohort('a','binary-v1','full',['x'])!==rankifyRefCohort('a','binary-v1','quick',['x']),'mode isolation');
echo "Reference tests passed\n";
