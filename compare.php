<?php
require_once __DIR__.'/inc/bootstrap.php';
require_once __DIR__.'/inc/adaptive.php';
$WIEDERHOLUNGEN = RANKIFY_PAIR_REPETITIONS;

include 'inc/validate.php';
$kartensetPfad = validate_set_path($_GET['set'] ?? '');
if (!$kartensetPfad) {
    http_response_code(400);
    exit('Invalid set');
}
$mode = rankifyAdaptiveMode($_GET['mode'] ?? 'full');
$sessionKey = rankifySessionKey($kartensetPfad, $mode);
$modeSuffix = rankifyModeSuffix($mode);
include 'inc/lang.php';
include 'inc/kartenset_loader.php';
include 'inc/session_handler.php';
include 'inc/vergleichslogik.php';
include 'inc/csrf.php';
require_once __DIR__.'/inc/comparison_input.php';
header('Cache-Control: no-store, private');

// Reset-Logik
if (isset($_GET['reset'])) {
    resetProgress($sessionKey);
    header("Location: compare.php?set=" . urlencode($kartensetPfad) . $modeSuffix);
    exit;
}

// Karten laden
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
if ($mode !== 'full' && !rankifyAdaptiveSupported(count($ids))) { http_response_code(400); exit('Adaptive mode supports 2–150 cards.'); }
$budget = rankifyAdaptiveBudget(count($ids), $mode);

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

// Fortschritt laden
$progress = loadProgress($sessionKey);
$antworten = isset($progress['antworten']) && is_array($progress['antworten']) ? $progress['antworten'] : [];
$paare = isset($progress['paare']) && is_array($progress['paare']) ? $progress['paare'] : null;
$instruktion_gelesen = isset($progress['instruktion_gelesen']) ? $progress['instruktion_gelesen'] : false;

// Erstinitialisierung, falls nötig
if ((empty($paare) || !is_array($paare)) && empty($antworten)) {
    $paare = $mode === 'full' ? alleVergleichspaare($ids, $WIEDERHOLUNGEN) : rankifyAdaptiveInitial($ids, $budget);
    $antworten = [];
    $instruktion_gelesen = false;
    $progress = [
        'paare' => $paare,
        'antworten' => $antworten,
        'instruktion_gelesen' => $instruktion_gelesen,
        'response_mode' => 'binary',
        'comparison_mode' => $mode,
        'budget' => $budget,
        'card_fingerprint' => hash('sha256', serialize($karten)),
    ];
    saveProgress($sessionKey, $progress);
}

// Protect an adaptive session against changes to the underlying CSV.
if ($mode !== 'full' && ($progress['card_fingerprint'] ?? '') !== hash('sha256', serialize($karten))) {
    http_response_code(409);
    exit('Card set changed. Restart this mode from the overview or reset the session.');
}
if ($mode !== 'full') $budget = (int)($progress['budget'] ?? $budget);

// Falls alle Paare beantwortet sind, weiterleiten zu den Ergebnissen
if (empty($paare) && !empty($antworten)) {
    header("Location: results.php?set=" . urlencode($kartensetPfad) . $modeSuffix);
    exit;
}

// Completed legacy sessions redirect above; in-progress sessions keep their winners.
if (($progress['response_mode'] ?? '') !== 'binary') {
    $progress['response_mode'] = 'binary';
    saveProgress($sessionKey, $progress);
}
function now_millis() { return round(microtime(true) * 1000); }

csrf_check();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['instruktion_gelesen'])) {
        if (($_POST['ranking_consent']??'')!=='yes') { http_response_code(400);exit('Einwilligung nicht erteilt.'); }
        $instruktion_gelesen = true;
        $progress['instruktion_gelesen'] = true;
        saveProgress($sessionKey, $progress);
        header("Location: compare.php?set=".urlencode($kartensetPfad) . $modeSuffix);
        exit;
    } elseif (isset($_POST['id1'], $_POST['id2'], $_POST['bewertung'], $_POST['show_left'], $_POST['zeit_start'])) {
        if (!$instruktion_gelesen || !rankifyValidComparison($paare[0] ?? null, $_POST)) {
            rankifyDiagnosticEvent('invalid_comparison', ['page'=>'compare.php']);
            http_response_code(409);
            exit('Invalid or outdated comparison. Reload the page and try again.');
        }
        $antworten[] = [
            'id1' => $_POST['id1'],
            'id2' => $_POST['id2'],
            'bewertung' => (int)$_POST['bewertung'],
            'show_left' => $_POST['show_left'],
            'zeit_start' => is_scalar($_POST['zeit_start']) ? max(0, min(now_millis(), (int)$_POST['zeit_start'])) : 0,
            'zeit_ende' => now_millis(),
        ];
        array_shift($paare);
        if ($mode !== 'full' && !$paare && count($antworten)<$budget) {
            $fit=rankifyAdaptiveFit($ids,$antworten,$progress['adaptive_theta']??null);
            $progress['adaptive_theta']=$fit['theta'];
            $next=rankifyAdaptiveNext($ids,$fit,$mode);
            if ($next !== null) $paare=[$next];
        }
        $progress['paare'] = $paare;
        $progress['antworten'] = $antworten;
        saveProgress($sessionKey, $progress);
        header("Location: compare.php?set=".urlencode($kartensetPfad) . $modeSuffix);
        exit;
    }
}

$gesamt = $mode === 'full' ? rankifyPairCount(count($ids)) : $budget;
$fortschritt = $gesamt ? (100 * (count($antworten) / $gesamt)) : 0;

include 'navbar.php';
?>
<div class="container py-3">
    <!-- Hero Section -->
    <div class="compare-hero">
      <div class="compare-hero-logo" aria-label="Logo">R</div>
      <div class="compare-hero-content">
        <div class="compare-hero-title-row">
          <span class="compare-hero-title"><?=t('progress')?>: </span>
          <span class="progress-chip"><?=round($fortschritt)?>%</span>
          <small><?=count($antworten)?> / <?=$gesamt?><?php if($mode!=='full'): ?> · <?=htmlspecialchars(t('adaptive_'.$mode))?><?php endif; ?></small>
        </div>
        <div class="compare-hero-text"><?=t('comparison_question')?></div>
      </div>
    </div>


    <!-- Fortschritt -->
    <div class="mb-4">
        <div class="progress" style="height:1.6rem;">
            <div class="progress-bar" role="progressbar" style="width: <?=round($fortschritt)?>%;" aria-valuenow="<?=round($fortschritt)?>" aria-valuemin="0" aria-valuemax="100">
                <?=round($fortschritt)?>%
            </div>
        </div>
    </div>

    <!-- Instruktionsphase -->
    <?php if (!$instruktion_gelesen): ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?=csrf_token()?>">
            <div class="rf-panel"><p>Du entscheidest freiwillig, ob du dieses Kartenset bearbeiten möchtest. Antworten und mögliche sensible Rückschlüsse werden für die Ergebnisberechnung vorübergehend in der Sitzung verarbeitet. <a href="privacy.php">Datenschutz</a>.</p><label class="d-flex gap-2"><input type="checkbox" name="ranking_consent" value="yes" required><span>Ich bin mindestens 18 Jahre alt und willige ausdrücklich in die Verarbeitung meiner Angaben für dieses Ranking ein, auch soweit sie besondere Kategorien personenbezogener Daten betreffen.</span></label></div>
            <div class="alert alert-info" style="font-size:1.15em;">
                <b><?=t('instructions_title') ?? "Instruktionen"?></b><br>
                <?=t('instructions_text') ?? ""?>
                <?php if($mode!=='full'): ?><p class="small mt-2 mb-0"><?=htmlspecialchars(t('adaptive_instructions'))?></p><?php endif; ?>
            </div>
            <button class="btn btn-primary" name="instruktion_gelesen" value="1"><?=t('instruction_continue') ?? "Starten"?></button>
        </form>
        </div></body></html>
        <?php exit; ?>
    <?php endif; ?>

    <?php
    // ==== Sicherstellen, dass das nächste Paar gültig ist! ====
    $valide = false;
    if (isset($paare[0]) && is_array($paare[0]) && count($paare[0]) === 2 &&
        isset($karten[$paare[0][0]]) && isset($karten[$paare[0][1]])) {
        $valide = true;
    }

    if (!$valide) {
        $debugData = "paare: " . print_r($paare, true) .
                     "karten: " . print_r($karten, true) .
                     "ids: " . print_r($ids, true);
        $dir = dirname(DEBUG_LOG_FILE);
        if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
        if (is_writable($dir)) {
            file_put_contents(DEBUG_LOG_FILE, '['.date('c')."]\n".$debugData."\n\n", FILE_APPEND);
        }
        if (DEV_MODE) {
            echo "<div style='background:#fff3cd;color:#856404;padding:1.2em;margin:2em 0;border-radius:10px;font-family:monospace;'>";
            echo "<b>Debug-Infos:</b><br>";
            echo "<b>\$paare:</b><pre>" . htmlspecialchars(print_r($paare, true)) . "</pre>";
            echo "<b>\$karten:</b><pre>" . htmlspecialchars(print_r($karten, true)) . "</pre>";
            echo "<b>\$ids:</b><pre>" . htmlspecialchars(print_r($ids, true)) . "</pre>";
            echo "</div>";
        }
        ?>
        <div class="alert alert-danger mt-5">
            <?=langf(t('compare_invalid_pairs'), 'compare.php?set='.urlencode($kartensetPfad).$modeSuffix.'&reset=1')?>
        </div>
        </body></html>
        <?php exit;
    }

    $aktuellesPaar = $paare[0];
    $show_left = random_int(0,1) ? 'normal' : 'swapped';
    if($show_left === 'swapped') $aktuellesPaar = array_reverse($aktuellesPaar);
    $karte1 = $karten[$aktuellesPaar[0]];
    $karte2 = $karten[$aktuellesPaar[1]];
    ?>

    <form method="post" class="rankify-choice-grid" id="vergleichsbereich" autocomplete="off" aria-label="<?=htmlspecialchars(t('comparison_question'))?>">
      <input type="hidden" name="csrf_token" value="<?=csrf_token()?>">
      <input type="hidden" name="id1" value="<?=htmlspecialchars($karte1['id'])?>">
      <input type="hidden" name="id2" value="<?=htmlspecialchars($karte2['id'])?>">
      <input type="hidden" name="show_left" value="<?=htmlspecialchars($show_left)?>">
      <input type="hidden" name="zeit_start" id="zeit_start" value="<?=now_millis()?>">
      <button type="submit" name="bewertung" value="2" class="card card-compare rankify-choice">
        <span class="rankify-choice-title"><?=htmlspecialchars($karte1['title'])?></span>
        <?php if ($karte1['subtitle'] !== ''): ?><span class="rankify-choice-subtitle"><?=htmlspecialchars($karte1['subtitle'])?></span><?php endif; ?>
      </button>
      <span class="vs-badge rankify-choice-vs" aria-hidden="true">vs.</span>
      <button type="submit" name="bewertung" value="3" class="card card-compare rankify-choice">
        <span class="rankify-choice-title"><?=htmlspecialchars($karte2['title'])?></span>
        <?php if ($karte2['subtitle'] !== ''): ?><span class="rankify-choice-subtitle"><?=htmlspecialchars($karte2['subtitle'])?></span><?php endif; ?>
      </button>
    </form>
    <script>
      (function () {
        const form = document.getElementById('vergleichsbereich');
        document.getElementById('zeit_start').value = Date.now();
        form.addEventListener('submit', function (event) {
          if (form.dataset.submitting === '1') { event.preventDefault(); return; }
          form.dataset.submitting = '1';
          if (event.submitter) event.submitter.classList.add('is-selected');
          form.setAttribute('aria-busy', 'true');
        });
        window.addEventListener('pageshow', function (event) {
          if (event.persisted) {
            delete form.dataset.submitting;
            form.removeAttribute('aria-busy');
            form.querySelectorAll('.is-selected').forEach(el => el.classList.remove('is-selected'));
          }
        });
      })();
    </script>
    <div class="text-center mt-4">
        <a href="index.php" class="btn btn-secondary"><?=t('back_to_sets')?></a>
    </div>
</div>
<?php include 'footer.php'; ?>
</body>
</html>
