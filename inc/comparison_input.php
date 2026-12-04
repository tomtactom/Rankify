<?php
function rankifyValidComparison($pair, $post) {
    if (!is_array($pair) || count($pair)!==2) return false;
    $i=$post['id1']??null; $j=$post['id2']??null;
    $vote=$post['bewertung']??null; $orientation=$post['show_left']??null;
    if (!is_string($i)||!is_string($j)||!in_array($vote,['1','2','3','4'],true)||
        !in_array($orientation,['normal','swapped'],true)) return false;
    $expected=array_map('strval',$pair);
    if ($orientation==='swapped') $expected=array_reverse($expected);
    return [$i,$j]===$expected;
}
