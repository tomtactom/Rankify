<?php
require_once __DIR__.'/config.php';
function rankifyPairCount($n) {
    $n = max(0, (int)$n);
    return intdiv($n * max(0, $n - 1), 2) * RANKIFY_PAIR_REPETITIONS;
}
function rankifyEstimatedDuration($n, $lang = 'de') {
    return rankifyDurationForPairs(rankifyPairCount($n), $lang);
}
function rankifyDurationForPairs($pairs, $lang = 'de') {
    $seconds = $pairs * RANKIFY_ESTIMATED_SECONDS_PER_PAIR;
    if ($seconds < 60) return $seconds . ($lang === 'de' ? ' Sek.' : ' sec');
    $minutes = (int)ceil($seconds / 60);
    if ($minutes < 60) return $minutes . ' min';
    return intdiv($minutes, 60) . ' h' . ($minutes % 60 ? ' ' . ($minutes % 60) . ' min' : '');
}
function rankifyCardCount($path) {
    $handle = @fopen($path, 'rb');
    if (!$handle) return 0;
    fgets($handle);
    $ids = [];
    while (($line = fgets($handle)) !== false) {
        $row = str_getcsv($line, ';', '"', '\\');
        if (count($row) >= 3) $ids[$row[0]] = true;
    }
    fclose($handle);
    return count($ids);
}
