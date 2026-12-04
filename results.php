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
    if (empty($progress['antworten']) || !isset($progress['paare']) || !is_array($progress['paare']) || count($progress['paare']) !== 0) { http_response_code(409); exit('Incomplete session'); }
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

require_once 'inc/reference.php';
require_once 'inc/report.php';
header('Cache-Control: no-store, private');
$setDisplay = preg_replace('/(_[a-z]{2})?\\.csv$/','',basename($kartensetPfad));
$cohort=rankifyRefCohort($kartensetPfad,$scoreVersion,$mode,$karten);
$token=rankifyRefToken();
$reference=null;
$notice='';
$hist=json_decode($_COOKIE['rankify_history']??'[]',true);
if(!is_array($hist)) $hist=[];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check();
    if(isset($_POST['save_history']) && ($_POST['profile_consent']??'')==='yes') {
        $entry=['time'=>date('c'),'set'=>$kartensetPfad,'scores'=>$scores,'method'=>$method,'score_version'=>$scoreVersion,'mode'=>$mode,'comparisons'=>count($antworten)];
        $hist[]=$entry;
        $notice=rankifyHistoryCookie($hist)>0?'Ergebnis im Browserprofil gespeichert.':'Dieses Ergebnis ist zu groß für den Browser-Cookie. Nutze den PDF- oder JSON-Export.';
    }
    if(isset($_POST['contribute']) && rankifyRefEnabled() && ($_POST['consent']??'')==='yes') {
        try {
            $token=$token??($_SESSION['rankify_ref_token']??bin2hex(random_bytes(32)));
            $saved=rankifyRefSave($cohort,$scores,$token); rankifyRefCookie($token);$_SESSION['rankify_ref_token']=$token;
            $notice=$saved?'Dein freiwilliger Beitrag wurde gespeichert.':'Für dieses Kartenset und diesen Modus liegt bereits ein Beitrag vor.';
        } catch(Throwable $e) { $notice='Der Beitrag konnte nicht gespeichert werden.'; rankifyDiagnosticEvent('db_error',['page'=>'results.php']); }
    }
}
if(rankifyRefEnabled()) try { $reference=rankifyRefFetch($cohort,$scores,$token); } catch(Throwable $e){rankifyDiagnosticEvent('db_error',['page'=>'results.php']);}
if(isset($_GET['pdf'])) {
    rankifyReport($setDisplay,$karten,$scores,$scoreVersion,$mode,count($antworten),$adaptiveSummary,$reference,null,$method);
    exit;
}
$normData=$normGlobal=null;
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

$fullAPA_de=rankifyReportText($setDisplay,$karten,$scores,$scoreVersion,$mode,$totalVergleiche,$adaptiveSummary,$reference,'de',$method);
$fullAPA_en=rankifyReportText($setDisplay,$karten,$scores,$scoreVersion,$mode,$totalVergleiche,$adaptiveSummary,$reference,'en',$method);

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

    <section class="rf-panel">
      <h2>Empirische Vergleichswerte</h2>
      <p>Vergleich mit freiwillig Teilnehmenden desselben Kartensets, derselben Kartenversion und desselben Modus. Die Stichprobe ist selbstselektiv und nicht repräsentativ.</p>
      <?php if($notice): ?><p role="status"><?=htmlspecialchars($notice)?></p><?php endif; ?>
      <?php if($reference && $reference['items']): ?>
      <p>Referenzstichprobe: n = <?=$reference['n']?> (eigener Beitrag ausgeschlossen). PR = empirischer Prozentrang mit mittlerer Rangposition bei Gleichstand. M = Mittelwert, SD = Stichprobenstandardabweichung.</p>
      <div class="table-responsive"><table class="table"><thead><tr><th>Karte</th><th>Eigener Wert</th><th>M</th><th>SD</th><th>PR</th></tr></thead><tbody>
      <?php foreach($scores as $id=>$score): $item=$reference['items'][$id]; ?><tr><td><?=htmlspecialchars($karten[$id]['title'])?></td><td><?=$score?></td><td><?=round($item['mean'],2)?></td><td><?=round($item['sd'],2)?></td><td><?=round($item['percentile'])?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <?php elseif($reference): ?><p>Für deskriptive Vergleiche werden mindestens <?=RANKIFY_REF_MIN?> andere Beiträge benötigt. Bisher: <?=$reference['n']?>.</p>
      <?php else: ?><p>Die Referenzdatenerhebung ist derzeit nicht verfügbar oder noch nicht freigeschaltet.</p><?php endif; ?>
      <?php if(rankifyRefEnabled()): ?><form method="post">
      <input type="hidden" name="csrf_token" value="<?=csrf_token()?>">
      <label class="d-flex gap-2"><input type="checkbox" name="consent" value="yes" required><span>Ich bin mindestens 18 Jahre alt und willige ausdrücklich freiwillig ein, dass mein Präferenzprofil (auch mögliche sensible Rückschlüsse), Kartenset, Modellversion und ein pseudonymer Löschschlüssel bis zu zwei Jahre zur Berechnung von Vergleichswerten gespeichert werden. Ich kann die Einwilligung im Profil widerrufen. <a href="privacy.php">Datenschutz</a>.</span></label>
      <button class="btn btn-outline-primary mt-2" name="contribute" value="1">Freiwillig beitragen</button></form><?php endif; ?>
    </section>
    <section class="rf-panel"><h2>Ergebnis mitnehmen</h2>
      <div class="rf-actions"><a class="btn btn-primary" href="?set=<?=urlencode($kartensetPfad)?><?=$modeSuffix?>&amp;pdf=1">PDF-Bericht herunterladen</a>
      <form method="post"><input type="hidden" name="csrf_token" value="<?=csrf_token()?>"><label class="d-flex gap-2"><input type="checkbox" name="profile_consent" value="yes" required><span>Ich willige ausdrücklich in die Speicherung meines Profils, auch möglicher sensibler Angaben, im Browser-Cookie ein.</span></label><button class="btn btn-outline-primary mt-2" name="save_history" value="1">Im Profil speichern</button></form></div>
      <p class="small">Der PDF-Bericht enthält dein vollständiges Ergebnis. Speichern im Profil ist freiwillig.</p>
      <details class="rf-faq"><summary>Ergebnis als Bild teilen</summary>
      <p>Das Bild wird lokal erzeugt. Nur die ausgewählten obersten Präferenzen werden angezeigt. Überprüfe die Vorschau vor dem Teilen.</p>
      <label for="shareCount">Anzahl der Karten</label><select id="shareCount" class="form-select"><option value="1">1</option><option value="3" selected>3</option><option value="5">5</option></select>
      <canvas id="sharePreview" width="1080" height="1350" role="img" aria-label="Vorschau des Ergebnisbildes" style="width:min(100%,360px);height:auto;display:block;margin:1rem auto"></canvas>
      <div class="rf-actions"><button type="button" class="btn btn-primary" id="shareNative">Bild und Text teilen</button><button type="button" class="btn btn-outline-primary" id="shareDownload">PNG herunterladen</button><button type="button" class="btn btn-outline-primary" id="shareCopy">Begleittext kopieren</button></div>
      <p id="shareStatus" role="status"></p></details>
    </section>
    <script type="application/json" id="shareData"><?=json_encode(['set'=>$setDisplay,'items'=>array_values(array_map(function($id)use($karten,$scores){return ['title'=>$karten[$id]['title'],'score'=>$scores[$id]];},array_keys($scores))),'probability'=>rankifyIsProbability($scoreVersion)],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE)?></script>
    <script src="assets/js/share.js" defer></script>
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
            <button type="button" onclick="copyAPA()" id="copyApaButton" class="btn btn-success btn-sm float-end"><?=t('copy_output') ?: "Kopieren"?></button>
        </div>
        <textarea id="apaOutput" class="form-control<?=(!$apa_de_first?' d-none':'')?>" style="min-height:180px; font-size:1em; background:#fff; border-radius:1em; padding:1em;" readonly><?=htmlspecialchars(trim($fullAPA_de), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')?></textarea>
        <textarea id="apaOutput_en" class="form-control<?=($apa_de_first?' d-none':'')?>" style="min-height:180px; font-size:1em; background:#fff; border-radius:1em; padding:1em;" readonly><?=htmlspecialchars(trim($fullAPA_en), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')?></textarea>
    </div>
    <script>
    async function copyAPA() {
        const txt=document.querySelector('#apaOutput:not(.d-none),#apaOutput_en:not(.d-none)');
        const button=document.getElementById('copyApaButton');
        try { await navigator.clipboard.writeText(txt.value); button.textContent='Kopiert'; }
        catch(e){txt.focus();txt.select();button.textContent='Ctrl+C';}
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
