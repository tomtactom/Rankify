<?php
require_once __DIR__.'/../inc/comparison_input.php';
require_once __DIR__.'/../inc/validate.php';
function ensure($condition,$name) { if (!$condition) throw new RuntimeException($name); }
$pair=['a','b'];
$post=['id1'=>'a','id2'=>'b','bewertung'=>'2','show_left'=>'normal'];
ensure(rankifyValidComparison($pair,$post),'normal pair');
ensure(rankifyValidComparison($pair,array_replace($post,['id1'=>'b','id2'=>'a','show_left'=>'swapped'])),'swapped pair');
ensure(!rankifyValidComparison($pair,array_replace($post,['id1'=>'c'])),'unknown card');
ensure(!rankifyValidComparison($pair,array_replace($post,['bewertung'=>'9'])),'invalid rating');
ensure(!rankifyValidComparison($pair,array_replace($post,['bewertung'=>'1'])),'old strong rating rejected');
ensure(rankifyValidComparison($pair,array_replace($post,['bewertung'=>'3'])),'second card');
ensure(!rankifyValidComparison($pair,array_replace($post,['id1'=>['a']])),'array input');
ensure(!rankifyValidComparison(['b','c'],$post),'stale pair');
ensure(!rankifyValidComparison(null,$post),'finished set');
ensure(validate_set_path(['a'])===null,'array path');
ensure(validate_set_path('punkte/../settings.php')===null,'traversal');
ensure(validate_set_path("punkte/a\0.csv")===null,'NUL');
ensure(validate_set_path('punkte/not-a-real-set.csv')===null,'missing file');
require_once __DIR__.'/../inc/duration.php';
ensure(rankifyPairCount(73)===2628,'pair count');
ensure(rankifyEstimatedDuration(73)==='3 h 39 min','duration');
ensure(rankifyEstimatedDuration(2)==='5 Sek.','small set');
echo "Stability checks passed.\n";
