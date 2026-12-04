<?php
require_once __DIR__.'/inc/bootstrap.php';
require_once __DIR__.'/inc/adaptive.php';
$mode=rankifyAdaptiveMode($_GET['mode']??'full');
$modeSuffix=rankifyModeSuffix($mode);
if (isset($_GET['export_json']) && !headers_sent()) {
    include 'inc/validate.php';
    $kartensetPfad = validate_set_path($_GET['set'] ?? '');
    if (!$kartensetPfad) {
        http_response_code(400);
        exit('Invalid set');
    }
    include 'inc/lang.php';
    include 'inc/kartenset_loader.php';
    include 'inc/session_handler.php';
    include 'inc/vergleichslogik.php';

    $progress = loadProgress(rankifySessionKey($kartensetPfad,$mode));
    $antworten = isset($progress['antworten']) && is_array($progress['antworten']) ? $progress['antworten'] : [];

    if (!$kartensetPfad || !file_exists('data/'.$kartensetPfad)) {
        http_response_code(404);
        exit;
    }
    $daten = array_map(function($line){ return str_getcsv($line, ';'); }, file('data/'.$kartensetPfad));
    $kopf = array_shift($daten);
    $karten = [];
    foreach($daten as $zeile) {
        if (count($zeile) < 3) continue;
        $karten[$zeile[0]] = ['id'=>$zeile[0],'title'=>$zeile[1],'subtitle'=>$zeile[2]];
    }
    $ids = array_keys($karten);
    $method = $mode === 'full' ? rankifyMethod($kartensetPfad) : 'bradleyterry';
    $scoreVersion = $mode === 'full' ? rankifyScoreVersion($method, $progress['response_mode'] ?? 'legacy') : rankifyAdaptiveVersion($mode);
    $adaptiveSummary = null;
    if ($mode !== 'full') {
        if (!rankifyAdaptiveSupported(count($ids)) || !empty($progress['paare']) ||
            count($antworten) !== (int)($progress['budget'] ?? -1) ||
            ($progress['card_fingerprint'] ?? '') !== hash('sha256', serialize($karten))) {
            http_response_code(409); exit('Adaptive session incomplete or card set changed.');
        }
        $adaptiveSummary = rankifyAdaptiveSummary($ids,$antworten);
    }
    $scores = $adaptiveSummary !== null ? $adaptiveSummary['scores'] : rankifyScores($ids, $antworten, $method, $progress['response_mode'] ?? 'legacy');

    header('Content-Type: application/json');
    header('Content-Disposition: attachment; filename="rankifmy_results.json"');
    echo json_encode([
        'kartenset' => $kartensetPfad,
        'scores' => $scores,
        'method' => $method,
        'score_version' => $scoreVersion,
        'comparison_mode' => $mode,
        'adaptive_uncertainty' => $adaptiveSummary === null ? null : array_diff_key($adaptiveSummary,['scores'=>true]),
        'score_unit' => rankifyIsProbability($scoreVersion) ? 'mean_win_probability_percent' : 'points',
        'antworten' => $antworten,
        'zeitpunkt' => date('c'),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

include_once 'inc/validate.php';
$kartensetPfad = validate_set_path($_GET['set'] ?? '');
if (!$kartensetPfad) {
    http_response_code(400);
    exit('Invalid set');
}
include 'inc/lang.php';
include 'inc/kartenset_loader.php';
include 'inc/session_handler.php';
include 'inc/vergleichslogik.php';
include 'inc/csrf.php';

if (!function_exists('langf')) {
    function langf($text, ...$args) { return vsprintf($text, $args); }
}

// ======================
// DEMOGRAFIE HANDLING
// ======================

function hasDemographicCookie() {
    return isset($_COOKIE['rankifmy_demografie']);
}

function getDemographicCookie() {
    if (!hasDemographicCookie()) return null;
    return json_decode($_COOKIE['rankifmy_demografie'], true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_check();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['skip_demografie'])) {
    $_SESSION['demografie_skipped'] = true;
    header("Location: results.php?set=" . urlencode($kartensetPfad) . $modeSuffix);
    exit;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['demografie'])) {
    csrf_check();
    $age = filter_var($_POST['alter'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>6,'max_range'=>99]]);
    if ($age === false || $age === null || !in_array($_POST['geschlecht'] ?? '', ['','w','m','d'], true) ||
        !in_array($_POST['abschluss'] ?? '', ['','kein','hs','rs','abi','beruf','stud','phd','sonst'], true)) {
        http_response_code(400);
        exit('Invalid demographics');
    }
    $data = [
        'alter'      => $age,
        'geschlecht' => $_POST['geschlecht'] ?? '',
        'abschluss'  => $_POST['abschluss'] ?? '',
    ];
    // Optional: Geo-IP-API hier ergänzen
    setcookie('rankifmy_demografie', json_encode($data), [
        'expires' => time()+365*24*3600,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    header("Location: results.php?set=" . urlencode($kartensetPfad) . $modeSuffix);
    exit;
}

if (!hasDemographicCookie() && empty($_SESSION['demografie_skipped'])) {
    include('navbar.php');
?>
    <div class="demografie-form">
        <h2><?=t('demographic_title') ?? 'Kurz vor dem Ergebnis...'?></h2>
        <p class="demografie-hinweis"><?=t('demographic_note') ?? 'Diese Angaben sind freiwillig und werden nur pseudonymisiert zur Verbesserung der Vergleichswerte verwendet.'?></p>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?=csrf_token()?>">
            <div class="mb-3">
                <label for="alter" class="form-label"><?=t('demographic_age') ?? 'Wie alt bist du?'?></label>
                <input type="number" min="6" max="99" class="form-control" name="alter" id="alter" required placeholder="z.B. 27">
            </div>
            <div class="mb-3">
                <label for="geschlecht" class="form-label"><?=t('demographic_gender') ?? 'Geschlecht'?></label>
                <select class="form-select" name="geschlecht" id="geschlecht" required>
                    <option value=""><?=t('demographic_nosay') ?? 'Keine Angabe'?></option>
                    <option value="w"><?=t('demographic_female') ?? 'weiblich'?></option>
                    <option value="m"><?=t('demographic_male') ?? 'männlich'?></option>
                    <option value="d"><?=t('demographic_diverse') ?? 'divers'?></option>
                </select>
            </div>
            <div class="mb-3">
                <label for="abschluss" class="form-label"><?=t('demographic_edu') ?? 'Abschluss'?></label>
                <select class="form-select" name="abschluss" id="abschluss" required>
                    <option value=""><?=t('demographic_nosay') ?? 'Keine Angabe'?></option>
                    <option value="kein"><?=t('demographic_edu_none') ?? 'Kein Abschluss'?></option>
                    <option value="hs"><?=t('demographic_edu_haupt') ?? 'Hauptschulabschluss'?></option>
                    <option value="re"><?=t('demographic_edu_realschule') ?? 'Mittlere Reife'?></option>
                    <option value="abi"><?=t('demographic_edu_abi') ?? 'Abitur'?></option>
                    <option value="beruf"><?=t('demographic_edu_voc') ?? 'Berufsausbildung'?></option>
                    <option value="stud"><?=t('demographic_edu_studium') ?? 'Studium'?></option>
                    <option value="phd"><?=t('demographic_edu_phd') ?? 'Promotion'?></option>
                    <option value="sonst"><?=t('demographic_edu_other') ?? 'Sonstiger Abschluss'?></option>
                </select>
            </div>
            <p class="small text-muted mb-2"><?=t('demographic_privacy') ?? 'Die Angaben werden anonym gespeichert und ausschlie\u00dflich f\u00fcr Forschungszwecke genutzt.'?></p>
            <input type="hidden" name="demografie" value="1">
            <button type="submit" class="btn btn-primary demografie-btn me-2"><?=t('demographic_submit') ?? 'Weiter zu den Ergebnissen'?></button>
            <button type="submit" name="skip_demografie" value="1" class="btn btn-secondary"><?=t('demographic_skip') ?? 'Ohne Angaben fortfahren'?></button>
        </form>
    </div>
    </body>
    </html>
    <?php exit;
}

// ======================
// BISHERIGER ERGEBNIS-CODE
// ======================

// Fortschritt laden
$progress = loadProgress(rankifySessionKey($kartensetPfad,$mode));
$antworten = isset($progress['antworten']) && is_array($progress['antworten']) ? $progress['antworten'] : [];
$paare = isset($progress['paare']) && is_array($progress['paare']) ? $progress['paare'] : null;

if (empty($antworten) || !is_array($paare) || !empty($paare)) {
    header("Location: compare.php?set=" . urlencode($kartensetPfad) . $modeSuffix);
    exit;
}

if (!$kartensetPfad || !file_exists('data/'.$kartensetPfad)) {
    header("Location: index.php?error=no_set");
    exit;
}
$daten = array_map(function($line){ return str_getcsv($line, ';'); }, file('data/'.$kartensetPfad));
$kopf = array_shift($daten);
$karten = [];
foreach($daten as $zeile) {
    if (count($zeile) < 3) continue;
    $karten[$zeile[0]] = ['id'=>$zeile[0],'title'=>$zeile[1],'subtitle'=>$zeile[2]];
}
$ids = array_keys($karten);

if (count($ids) < 2) {
    ?>
    <!DOCTYPE html>
    <html lang="<?=getLanguage()?>">
    <head>
        <meta charset="UTF-8">
        <title><?=t('error_not_found')?> – Rankifmy</title>
        <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    </head>
    <body>
    <?php include 'navbar.php'; ?>
    <div class="container">
        <div class="alert alert-warning mt-5">
            <?=t('error_no_set')?> (<?=t('error_too_few_cards') ?? "Zu wenig Karten im Set."?>) <br>
            <a href="index.php" class="btn btn-secondary mt-3"><?=t('back_to_sets')?></a>
        </div>
    </div>
    </body>
    </html>
    <?php
    exit;
}

// Shared model-specific scoring
$method = $mode === 'full' ? rankifyMethod($kartensetPfad) : 'bradleyterry';
$scoreVersion = $mode === 'full' ? rankifyScoreVersion($method, $progress['response_mode'] ?? 'legacy') : rankifyAdaptiveVersion($mode);
$adaptiveSummary = null;
if ($mode !== 'full') {
    if (!rankifyAdaptiveSupported(count($ids)) || !empty($progress['paare']) ||
        count($antworten) !== (int)($progress['budget'] ?? -1) ||
        ($progress['card_fingerprint'] ?? '') !== hash('sha256', serialize($karten))) {
        http_response_code(409); exit('Adaptive session incomplete or card set changed.');
    }
    $adaptiveSummary = rankifyAdaptiveSummary($ids,$antworten);
}
$scores = $adaptiveSummary !== null ? $adaptiveSummary['scores'] : rankifyScores($ids, $antworten, $method, $progress['response_mode'] ?? 'legacy');
$maxScore = rankifyIsProbability($scoreVersion) ? 100 : max($scores);

// Ergebnisse im Cookie speichern
$hist = isset($_COOKIE['rankify_history']) ? json_decode($_COOKIE['rankify_history'], true) : [];
if (!is_array($hist)) $hist = [];
if (!isset($progress['history_saved_version']) || $progress['history_saved_version'] !== $scoreVersion) {
    $hist[] = ['time'=>date('c'),'set'=>$kartensetPfad,'scores'=>$scores,'method'=>$method,'score_version'=>$scoreVersion];
    $progress['history_saved_version'] = $scoreVersion;
    saveProgress(rankifySessionKey($kartensetPfad,$mode), $progress);
}
if (count($hist) > 10) $hist = array_slice($hist, -10);
// Keep below browser cookie size limits including URL encoding.
while (count($hist)>1 && strlen(rawurlencode(json_encode($hist)))>3500) array_shift($hist);
setcookie('rankify_history', json_encode($hist), [
    'expires' => time()+365*24*3600,
    'path' => '/',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);

require_once 'inc/db.php';
$demoData = getDemographicCookie();
$skippedDemo = !hasDemographicCookie() && !empty($_SESSION['demografie_skipped']);
// Preserve old point-based norms. New model scores use a separate storage key.
$normPath = rankifyNormPath($kartensetPfad, $scoreVersion);
if (is_array($paare) && empty($paare) && !empty($antworten) &&
    (empty($progress['saved_to_db']) ||
     ($scoreVersion !== 'points-v1' && ($progress['saved_score_version'] ?? null) !== $scoreVersion))) {
    try {
        save_result_db($normPath, $scores, $demoData, $skippedDemo);
        $progress['saved_to_db'] = true;
        $progress['saved_score_version'] = $scoreVersion;
        saveProgress(rankifySessionKey($kartensetPfad,$mode), $progress);
    } catch (Throwable $e) {
        rankifyDiagnosticEvent('db_error', ['page'=>'results.php']);
    }
}

$normData = $normGlobal = null;
try {
    $normData = fetch_normative($normPath, $demoData);
    $normGlobal = fetch_normative($normPath, null);
} catch (Throwable $e) {
    rankifyDiagnosticEvent('db_error', ['page'=>'results.php']);
}

// Viele Figuren (SVG/Emoji)
$figuren = [
    0=>"🦁", 1=>"🦉", 2=>"🐧", 3=>"🐢", 4=>"🐱", 5=>"🦊", 6=>"🐼", 7=>"🐸", 8=>"🦄", 9=>"🐯",
    10=>"🦒",11=>"🐘",12=>"🐬",13=>"🦩",14=>"🐿️",15=>"🐨",16=>"🦜",17=>"🐧",18=>"🦢",19=>"🦔"
];
function getFigur($rank) { global $figuren; return $figuren[$rank] ?? "🎲"; }

// Meta-Auswertung (Konsistenz etc.)
$totalVergleiche = count($antworten);
$konsistenz_paare = 0;
$wiederholte_paare = 0;
$konflikte = [];

// Compare repeated ratings in a canonical item orientation.
$pairVotes = [];
foreach ($antworten as $a) {
    $pair = [(string)$a['id1'], (string)$a['id2']];
    $vote = (int)$a['bewertung'];
    if (($progress['response_mode'] ?? '') === 'binary') $vote = $vote <= 2 ? 2 : 3;
    if (strcmp($pair[0], $pair[1]) > 0) {
        $pair = array_reverse($pair);
        $vote = 5 - $vote;
    }
    $key = json_encode($pair);
    $pairVotes[$key][] = $vote;
}
foreach ($pairVotes as $key => $votes) {
    if (count($votes) < 2) continue;
    $wiederholte_paare++;
    $counts = array_count_values($votes);
    if (count($counts) > 1) $konflikte[$key] = $counts;
    else $konsistenz_paare++;
}
$konsistenz = $wiederholte_paare > 0 ? round(100 * $konsistenz_paare / $wiederholte_paare) : null;
$konsistenz_de = $konsistenz === null ? 'nicht bestimmbar' : $konsistenz . '%';
$konsistenz_en = $konsistenz === null ? 'not available' : $konsistenz . '%';

// Antwortzeit (sofern getrackt)
$zeiten = array_filter(array_map(function($a){
    if (isset($a['zeit_start']) && isset($a['zeit_ende']) && $a['zeit_ende'] > $a['zeit_start']) {
        return ($a['zeit_ende'] - $a['zeit_start'])/1000;
    }
    return null;
}, $antworten));
$avgTime = count($zeiten) > 0 ? round(array_sum($zeiten)/count($zeiten),2) : null;

// Rangliste generieren
$ergebnisText_de = "";
$ergebnisText_en = "";
$platz = 1;
foreach($scores as $id => $score) {
    $karte = $karten[$id];
    $ergebnisText_de .= "{$platz}. {$karte['title']} ({$karte['subtitle']}) – {$score}" . rankifyScoreLabel($scoreVersion, 'de') . "\n";
    $ergebnisText_en .= "{$platz}. {$karte['title']} ({$karte['subtitle']}) – {$score}" . rankifyScoreLabel($scoreVersion, 'en') . "\n";
    $platz++;
}

// Methoden-Namen/Literatur/Citation für beide Sprachen:
$methodName_de = t('method_'.$method.'_de');
$methodName_en = t('method_'.$method.'_en');
if ($mode !== 'full') {
    $methodName_de=t('adaptive_method_de'); $methodName_en=t('adaptive_method_en');
}
if ($scoreVersion === 'binary-v1' || $scoreVersion === 'points-binary-v1') {
    $methodName_de = t('method_binary_'.$method.'_de');
    $methodName_en = t('method_binary_'.$method.'_en');
}
$citation_de   = t('citation_'.$method.'_de');
$citation_en   = t('citation_'.$method.'_en');
$lit_de        = t('lit_'.$method.'_de');
$lit_en        = t('lit_'.$method.'_en');

// Konflikt-Satz (nur falls Konflikte)
$konfliktSatz_de = count($konflikte) > 0 ? langf(t('apa_conflict_sentence_de'), count($konflikte)) : "";
$konfliktSatz_en = count($konflikte) > 0 ? langf(t('apa_conflict_sentence_en'), count($konflikte)) : "";

// Höchste Karte
reset($scores);
$firstKey = key($scores);
$highest_de = $karten[$firstKey]['title'] . " (" . $karten[$firstKey]['subtitle'] . ")";
$highest_en = $karten[$firstKey]['title'] . " (" . $karten[$firstKey]['subtitle'] . ")";

// Fließtext-Output bauen:
$fullAPA_de = langf(
    t('apa_results_de'),
    $methodName_de,
    $citation_de,
    $totalVergleiche,
    $konsistenz_de,
    $avgTime ?: 0,
    $konfliktSatz_de,
    $highest_de,
    "\n" . $ergebnisText_de,
    $lit_de
);

$fullAPA_en = langf(
    t('apa_results_en'),
    $methodName_en,
    $citation_en,
    $totalVergleiche,
    $konsistenz_en,
    $avgTime ?: 0,
    $konfliktSatz_en,
    $highest_en,
    "\n" . $ergebnisText_en,
    $lit_en
);

if (rankifyIsProbability($scoreVersion)) {
    $fullAPA_de .= "\n\n" . t('ranking_model_score_note_de');
    $fullAPA_en .= "\n\n" . t('ranking_model_score_note_en');
}

if ($adaptiveSummary !== null) {
    $fullAPA_de .= "\n\n".t('adaptive_uncertainty_note_de');
    $fullAPA_en .= "\n\n".t('adaptive_uncertainty_note_en');
}

// Welcher Output ist Default? → aus Cookie
$cookieLang = isset($_COOKIE['lang']) ? $_COOKIE['lang'] : getLanguage();
$apa_de_first = ($cookieLang === 'de');

include 'navbar.php';
?>
<div class="container py-3">

    <!-- Zusammenfassung oben -->
    <div class="summary-box">
        <b><?=t('summary') ?: "Zusammenfassung"?>:</b><br>
        <?=t('total_comparisons') ?: "Anzahl der Vergleiche"?>: <b><?=$totalVergleiche?></b>
        &nbsp; | &nbsp;<?=t('consistency') ?: "Konsistenz"?>: <span style="background:#ffd55b;padding:0 .4em;border-radius:.3em;"><?=htmlspecialchars(getLanguage() === 'de' ? $konsistenz_de : $konsistenz_en)?></span>
        &nbsp; | &nbsp;<?=t('avg_time') ?: "Ø Antwortzeit"?>: <span style="background:#b7e5f6;padding:0 .4em;border-radius:.3em;"><?=($avgTime !== null ? $avgTime."s" : "-")?></span>
    </div>

    <!-- Hero-Section -->
    <div class="compare-hero">
      <div class="compare-hero-logo" aria-label="Logo">R</div>
      <div class="compare-hero-content">
        <div class="compare-hero-title-row">
          <span class="compare-hero-title"><?=t('results') ?: "Ergebnisse"?></span>
        </div>
        <div class="compare-hero-text"><?=t('results_subtitle') ?: "Deine individuelle Rangfolge auf Basis deiner Vergleiche."?></div>
      </div>
    </div>

    <?php if ($adaptiveSummary !== null): ?>
        <p class="text-muted small"><?=htmlspecialchars(t('adaptive_uncertainty_note'))?></p>
    <?php endif; ?>
    <?php if (rankifyIsProbability($scoreVersion)): ?>
        <p class="text-muted small"><?=htmlspecialchars(t('ranking_model_score_note'))?></p>
    <?php endif; ?>
    <!-- RANGLISTE -->
    <div class="mb-5">
    <?php
    $rank = 0;
    foreach ($scores as $id => $score):
        $karte = $karten[$id];
        $barWidth = $maxScore > 0 ? (round($score / $maxScore * 100)) : 0;
        ?>
        <div class="rank-card">
            <span class="rank-medal"><?=getFigur($rank)?></span>
            <div class="rank-info">
                <div class="rank-title"><?=htmlspecialchars($karte['title'])?></div>
                <div class="rank-subtitle"><?=htmlspecialchars($karte['subtitle'])?></div>
                <?php if ($adaptiveSummary !== null): $interval=$adaptiveSummary['rank_intervals'][$id]; ?>
                    <small><?=htmlspecialchars(t('adaptive_rank_interval'))?>: <?=$interval['low']?>–<?=$interval['high']?><?php if($mode==='top10'): ?> · Top-<?=$adaptiveSummary['top_k']?>: <?=round(100*$interval['top_k_probability'])?> %<?php endif; ?></small>
                <?php endif; ?>
                <div class="rank-bar-bg mt-2 mb-2">
                    <div class="rank-bar" style="width:<?=$barWidth?>%; background:linear-gradient(90deg,#28d7ae 0%,#82d9f7 100%)"></div>
                </div>
            </div>
            <span class="rank-score"><?=$score?><?=htmlspecialchars(rankifyScoreLabel($scoreVersion, getLanguage()))?></span>
        </div>
    <?php $rank++; endforeach; ?>
    </div>

    <?php if($normData): ?>
    <div class="norm-box mb-5">
        <h4><?=t('norm_comparison_title') ?? 'Normwerte (deine Gruppe)'?> (n=<?=$normData['n']?>)</h4>
        <ol>
        <?php $r=1; foreach($normData['scores'] as $cid=>$val): $c=$karten[$cid]; ?>
            <li>#<?=$r++?> <?=htmlspecialchars($c['title'])?></li>
        <?php endforeach; ?>
        </ol>
    </div>
    <?php else: ?>
    <div class="norm-box mb-5 alert alert-info" role="alert">
        <?=t('norm_not_available') ?? 'Noch keine Normwerte verfügbar.'?>
    </div>
    <?php endif; ?>
    <?php if($normGlobal): ?>
    <div class="norm-box mb-5">
        <h4><?=t('norm_public_title') ?? 'Öffentliche Statistik'?> (n=<?=$normGlobal['n']?>)</h4>
        <ol>
        <?php $r=1; foreach($normGlobal['scores'] as $cid=>$val): $c=$karten[$cid]; if($r>5) break;?>
            <li>#<?=$r++?> <?=htmlspecialchars($c['title'])?></li>
        <?php endforeach; ?>
        </ol>
    </div>
    <?php endif; ?>

    <!-- BUTTONS -->
    <div class="results-btns">
        <a href="compare.php?set=<?=urlencode($kartensetPfad)?><?=$modeSuffix?>&reset=1" class="btn reset-btn"><?=t('restart_set') ?: "Set neu starten"?></a>
        <a href="index.php" class="btn btn-secondary"><?=t('back_to_sets') ?: "Zurück zur Übersicht"?></a>
        <a href="results.php?set=<?=urlencode($kartensetPfad)?><?=$modeSuffix?>&export_json=1" class="btn btn-info"><?=t('export_results') ?: "Ergebnisse exportieren"?></a>
    </div>

    <!-- APA/Copy Output -->
    <div class="copy-apa-wrap">
        <div class="apa-btns">
            <button type="button" onclick="switchApaLang('de')" class="btn btn-outline-primary btn-sm" id="btnApaDe">Deutsch</button>
            <button type="button" onclick="switchApaLang('en')" class="btn btn-outline-secondary btn-sm" id="btnApaEn">English</button>
            <button type="button" onclick="copyAPA()" class="btn btn-success btn-sm float-end"><?=t('copy_output') ?: "Kopieren"?></button>
        </div>
        <textarea id="apaOutput" class="form-control<?=(!$apa_de_first?' d-none':'')?>" style="min-height:180px; font-size:1em; background:#fff; border-radius:1em; padding:1em;" readonly><?=htmlspecialchars(trim($fullAPA_de), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')?></textarea>
        <textarea id="apaOutput_en" class="form-control<?=($apa_de_first?' d-none':'')?>" style="min-height:180px; font-size:1em; background:#fff; border-radius:1em; padding:1em;" readonly><?=htmlspecialchars(trim($fullAPA_en), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')?></textarea>
    </div>
    <script>
    function copyAPA() {
        var txt = document.getElementById('apaOutput').classList.contains('d-none')
            ? document.getElementById('apaOutput_en') : document.getElementById('apaOutput');
        txt.select();
        txt.setSelectionRange(0, 99999);
        document.execCommand("copy");
    }
    function switchApaLang(lang) {
        if(lang === 'en') {
            document.getElementById('apaOutput').classList.add('d-none');
            document.getElementById('apaOutput_en').classList.remove('d-none');
            document.getElementById('btnApaEn').classList.add('btn-primary');
            document.getElementById('btnApaEn').classList.remove('btn-outline-secondary');
            document.getElementById('btnApaDe').classList.remove('btn-primary');
            document.getElementById('btnApaDe').classList.add('btn-outline-primary');
        } else {
            document.getElementById('apaOutput').classList.remove('d-none');
            document.getElementById('apaOutput_en').classList.add('d-none');
            document.getElementById('btnApaDe').classList.add('btn-primary');
            document.getElementById('btnApaDe').classList.remove('btn-outline-primary');
            document.getElementById('btnApaEn').classList.remove('btn-primary');
            document.getElementById('btnApaEn').classList.add('btn-outline-secondary');
        }
    }
    // Default Output nach Cookie setzen:
    window.onload = function() {
        <?php if (!$apa_de_first): ?>
        switchApaLang('en');
        <?php endif; ?>
    }
    </script>

    <!-- KONFLIKTE -->
    <?php if(count($konflikte) > 0): ?>
        <div class="conflict-box mt-5">
            <div class="conflict-title mb-2">
                <span style="font-size:1.25em;vertical-align:middle;">⚠️</span>
                <?=t('conflict_pairs_title') ?: "Widersprüchliche Paare entdeckt!"?>
            </div>
            <div class="conflict-explainer mb-3">
                <?=t('conflict_pairs_explainer') ?:
                "Für diese Kartenpaare hast du in verschiedenen Durchgängen unterschiedlich abgestimmt. Das kommt vor – vielleicht weil die Karten ähnlich sind, du dir unsicher warst oder deine Bewertung variiert hat.<br>
                <b>Was tun?</b> Du kannst das Set neu starten und die Paare nochmal vergleichen, falls du ein eindeutigeres Ergebnis möchtest. Ansonsten zeigen wir dir trotzdem die beste Schätzung deiner Rangfolge."
                ?>
            </div>
            <?php foreach($konflikte as $key => $counts):
                $parts = json_decode($key, true);
                $n1 = $karten[$parts[0]]['title'] ?? $parts[0];
                $n2 = $karten[$parts[1]]['title'] ?? $parts[1];
                $countstr = [];
                foreach($counts as $wert=>$anz) $countstr[] = $wert . '×' . $anz;
                ?>
                <div class="conflict-pair-row mb-2">
                    <span class="conflict-icon">🔄</span>
                    <div>
                        <b><?=htmlspecialchars($n1)?> <span style="color:#888;">&#8596;</span> <?=htmlspecialchars($n2)?></b>
                        <span style="color:#666;font-size:.98em;">Abstimmungen: <?=implode(" · ", $countstr)?></span>
                    </div>
                </div>
<?php endforeach; ?>
        </div>
    <?php endif; ?>

</div>
<?php include 'footer.php'; ?>
</body>
</html>
