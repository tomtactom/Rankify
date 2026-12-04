<?php
/** Shared scoring for the result page, exports and model-specific norms. */
function rankifyMethod($setPath) {
    $method = explode('/', $setPath, 2)[0];
    return in_array($method, ['punkte', 'thurstone', 'bradleyterry'], true) ? $method : 'punkte';
}
function rankifyScoreVersion($method, $responseMode = 'legacy') {
    if ($responseMode === 'binary') return $method === 'punkte' ? 'points-binary-v1' : 'binary-v1';
    return $method === 'punkte' ? 'points-v1' : 'ordinal-v1';
}
function rankifyHistoryVersion($entry) {
    $version = $entry['score_version'] ?? '';
    return in_array($version, ['points-v1','ordinal-v1','points-binary-v1','binary-v1','adaptive-bt-v1-quick','adaptive-bt-v1-balanced','adaptive-bt-v1-precise','adaptive-bt-v1-top10'], true) ? $version : 'points-v1';
}
function rankifyIsProbability($version) {
    return in_array($version, ['ordinal-v1','binary-v1'], true) || rankifyIsAdaptiveVersion($version);
}
function rankifyIsAdaptiveVersion($version) {
    return is_string($version) && in_array($version,['adaptive-bt-v1-quick','adaptive-bt-v1-balanced','adaptive-bt-v1-precise','adaptive-bt-v1-top10'],true);
}
function rankifyScoreLabel($version, $lang) {
    return rankifyIsProbability($version) ? '%' : ($lang === 'de' ? ' Punkte' : ' points');
}
function rankifyNormPath($setPath, $version) {
    return $version === 'points-v1' ? $setPath : $setPath . '#' . $version;
}
// Standard logistic or normal CDF; the normal tail approximation is accurate
// to approximately 7.5e-8 in absolute probability (A&S 26.2.17).
function rankifyCdf($x, $method) {
    if ($x == 0.0) return 0.5;
    if ($method === 'bradleyterry') {
        $e = exp(-abs($x));
        return $x > 0 ? 1 / (1 + $e) : $e / (1 + $e);
    }
    $z = abs($x);
    $t = 1 / (1 + 0.2316419 * $z);
    $tail = 0.3989422804014327 * exp(-0.5 * $z * $z) * $t *
        (0.319381530 + $t * (-0.356563782 + $t * (1.781477937 + $t * (-1.821255978 + $t * 1.330274429))));
    return $x > 0 ? 1 - $tail : $tail;
}
function rankifyDensity($x, $method) {
    if ($method === 'bradleyterry') {
        $e = exp(-abs($x));
        return $e / ((1 + $e) ** 2);
    }
    return 0.3989422804014327 * exp(-0.5 * $x * $x);
}
// Four ordered categories with fixed symmetric cutpoints -1, 0, +1.
// Orient each observation winner-first, then use P(D>1) or P(0<D<=1).
// The latent difference D has location theta[winner]-theta[loser].
function rankifyObjective($theta, $observations, $method, $binary = false) {
    $gradient = [];
    $loss = 0.0;
    foreach ($theta as $id => $value) {
        $gradient[$id] = 0.5 * $value;
        $loss += 0.25 * $value * $value; // L2 penalty, lambda=0.5
    }
    foreach ($observations as [$winner, $loser, $strong]) {
        $d = $theta[$winner] - $theta[$loser];
        if ($binary) {
            $p = rankifyCdf($d, $method);
            $dp = rankifyDensity($d, $method);
        } elseif ($strong) {
            $p = rankifyCdf($d - 1, $method);
            $dp = rankifyDensity($d - 1, $method);
        } else {
            $p = $d > 1 ? rankifyCdf(1 - $d, $method) - rankifyCdf(-$d, $method)
                        : rankifyCdf($d, $method) - rankifyCdf($d - 1, $method);
            $dp = rankifyDensity($d, $method) - rankifyDensity($d - 1, $method);
        }
        $p = max($p, 1e-300);
        $loss -= log($p);
        $g = -$dp / $p;
        $gradient[$winner] += $g;
        $gradient[$loser] -= $g;
    }
    return [$loss, $gradient];
}
function rankifyScores($ids, $answers, $method, $responseMode = 'legacy') {
    $binary = $responseMode === 'binary';
    $scores = array_fill_keys($ids, 0);
    $observations = [];
    $degree = $scores;
    foreach ($answers as $a) {
        $i = $a['id1'] ?? null;
        $j = $a['id2'] ?? null;
        $v = $a['bewertung'] ?? null;
        if ((!is_string($i) && !is_int($i)) || (!is_string($j) && !is_int($j)) ||
            !isset($scores[$i], $scores[$j]) || (string)$i === (string)$j ||
            !in_array($v, [1, 2, 3, 4, '1', '2', '3', '4'], true)) continue;
        $v = (int)$v;
        $winner = $v <= 2 ? $i : $j;
        $loser = $v <= 2 ? $j : $i;
        $strong = $v === 1 || $v === 4;
        $scores[$winner] += (!$binary && $strong) ? 2 : 1;
        $observations[] = [$winner, $loser, $strong];
        $degree[$winner]++;
        $degree[$loser]++;
    }
    if ($method === 'punkte' || count($scores) < 2) {
        arsort($scores, SORT_NUMERIC);
        return $scores;
    }
    // Ridge-regularized maximum likelihood. Backtracking prevents overshoots;
    // the penalty keeps estimates finite even for undefeated/disconnected items.
    $theta = array_fill_keys(array_keys($scores), 0.0);
    $step = 1.0 / max(1, max($degree));
    [$loss, $gradient] = rankifyObjective($theta, $observations, $method, $binary);
    for ($iteration = 0; $iteration < 1000; $iteration++) {
        $norm2 = 0.0;
        $maxGradient = 0.0;
        foreach ($gradient as $g) {
            $norm2 += $g * $g;
            $maxGradient = max($maxGradient, abs($g));
        }
        if ($maxGradient < 1e-6) break;
        $trial = min(1.0, $step * 1.5);
        $accepted = false;
        for ($backtrack = 0; $backtrack < 40; $backtrack++, $trial *= 0.5) {
            $candidate = $theta;
            foreach ($gradient as $id => $g) $candidate[$id] -= $trial * $g;
            [$newLoss, $newGradient] = rankifyObjective($candidate, $observations, $method, $binary);
            if (is_finite($newLoss) && $newLoss <= $loss - 1e-4 * $trial * $norm2) {
                $theta = $candidate;
                $loss = $newLoss;
                $gradient = $newGradient;
                $step = $trial;
                $accepted = true;
                break;
            }
        }
        if (!$accepted) break;
    }
    // Score = mean model-predicted probability of beating another item,
    // on a 0-100 scale. Sort before rounding; 50 is neutral within the set.
    foreach ($theta as $id => $value) {
        $sum = 0.0;
        foreach ($theta as $other => $otherValue) {
            if ($id !== $other) $sum += rankifyCdf($value - $otherValue, $method);
        }
        $scores[$id] = 100 * $sum / (count($theta) - 1);
    }
    arsort($scores, SORT_NUMERIC);
    return array_map(function ($score) { return round($score, 2); }, $scores);
}
