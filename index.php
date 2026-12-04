<?php
require_once __DIR__.'/inc/bootstrap.php';
include 'inc/lang.php';
require_once __DIR__.'/inc/adaptive.php';

// Kartensets finden (durchsuche alle Unterordner in data/)
$verzeichnisse = ['punkte', 'thurstone', 'bradleyterry'];
$kartensets = [];

foreach ($verzeichnisse as $modell) {
    $dir = __DIR__."/data/$modell";
    if (!is_dir($dir)) continue;
    foreach (glob($dir.'/*.csv') as $file) {
        $filename = basename($file);
        $langcode = preg_match('/_([a-z]{2})\.csv$/', $filename, $m) ? $m[1] : '';
        $cardCount = rankifyCardCount($file);
        if ($cardCount < 2) continue;
        $kartensets[] = [
            'card_count' => $cardCount,
            'modell' => $modell,
            'filename' => $filename,
            'langcode' => $langcode,
            'displayname' => preg_replace('/(_[a-z]{2})?\.csv$/', '', $filename),
        ];
    }
}
usort($kartensets, function($a, $b) {
    return strcmp($a['displayname'], $b['displayname']);
});
?>
<script>
document.addEventListener("DOMContentLoaded", function() {
  var audio = document.getElementById('bgmusic');
  var btn = document.getElementById('musicToggle');
  var icon = document.getElementById('musicIcon');

  // Merke letzten Status im LocalStorage
  var isMuted = localStorage.getItem('musicMuted') !== 'false';
  if(audio) audio.muted = isMuted;
  if(icon) icon.textContent = isMuted ? "🔇" : "🔊";

  if(btn) btn.addEventListener('click', function(e){
    e.preventDefault();
    if(!audio) return;
    audio.muted = !audio.muted;
    icon.textContent = audio.muted ? "🔇" : "🔊";
    localStorage.setItem('musicMuted', audio.muted ? "true" : "false");
  });

  // Autoplay Workaround (Mobile): versuche nach erstem Interaktions-Klick zu starten
  function tryPlay() {
    if(audio && audio.paused && !audio.muted) {
      audio.play().catch(()=>{});
    }
    window.removeEventListener('click', tryPlay);
  }
  window.addEventListener('click', tryPlay);
});
</script>
<audio id="bgmusic" src="assets/audio/background.mp3" preload="none" loop></audio>
<?php
$background_audio = true; // Hiermit kann man den Mute-Button ausblenden (auf false)
include 'navbar.php';
?>

<div class="container py-4">

    <h1 class="mb-4"><?=t('sets_overview')?></h1>
    <p class="lead"><?=t('index_intro')?></p>
    <p class="rankify-overview-note"><?=htmlspecialchars(t('overview_modes_note'))?></p>

    <?php if(empty($kartensets)): ?>
        <div class="alert alert-warning"><?=t('error_no_set')?></div>
    <?php else: ?>
        <?php if(count($kartensets)>=8): ?><section class="rf-panel rf-filter"><div><label for="setSearch">Kartensets suchen / Search</label><input id="setSearch" type="search" class="form-control" placeholder="Werte, Arbeit, Emotionen …"></div><div><label for="setLanguage">Sprache / Language</label><select id="setLanguage" class="form-select"><option value="">Alle / All</option><option value="de">Deutsch</option><option value="en">English</option></select></div><div><label for="setSize">Umfang / Size</label><select id="setSize" class="form-select"><option value="">Alle / All</option><option value="short">2–8</option><option value="medium">9–20</option><option value="long">21+</option></select></div><p id="filterCount" class="small mb-0" aria-live="polite"></p></section><?php endif; ?>
<div class="cardset-list mb-4">
        <?php foreach($kartensets as $set): ?>
            <?php
                $setUrl='compare.php?set='.urlencode($set['modell'].'/'.$set['filename']);
                $supportsAdaptive=rankifyAdaptiveSupported($set['card_count']);
                $modes=$supportsAdaptive ? ['quick','balanced','precise','top10','full'] : ['full'];
                $modelLabels=['punkte'=>t('overview_points'),'bradleyterry'=>'Bradley–Terry','thurstone'=>'Thurstone'];
            ?>
            <article class="cardset rankify-overview-card" data-name="<?=htmlspecialchars($set['displayname'],ENT_QUOTES)?>" data-lang="<?=htmlspecialchars($set['langcode'])?>" data-count="<?=$set['card_count']?>">
                <header class="rankify-set-header">
                    <div class="cardset-title"><?=htmlspecialchars($set['displayname'])?></div>
                    <div class="cardset-meta">
                        <span class="modell-badge"><?=htmlspecialchars($modelLabels[$set['modell']])?></span>
                        <?php if($set['langcode']): ?><span class="lang-badge"><?=htmlspecialchars(strtoupper($set['langcode']))?></span><?php endif; ?>
                        <span class="rankify-set-count"><?=intval($set['card_count'])?> <?=htmlspecialchars(t('overview_cards'))?></span>
                    </div>
                </header>
                <div class="rankify-set-options">
                    <div class="rankify-options-heading"><span><?=htmlspecialchars(t('overview_mode'))?></span><span><?=htmlspecialchars(t('overview_time'))?></span></div>
                    <div class="rankify-mode-list">
                    <?php foreach($modes as $mode):
                        $label=$mode==='full'?t('overview_full'):t('adaptive_'.$mode);
                        $duration=rankifyDurationForPairs(rankifyAdaptiveBudget($set['card_count'],$mode),getLanguage());
                    ?>
                        <a class="rankify-mode-link rankify-mode-<?=htmlspecialchars($mode)?>" href="<?=htmlspecialchars($setUrl.rankifyModeSuffix($mode))?>">
                            <span class="rankify-mode-name"><?=htmlspecialchars($label)?></span>
                            <span class="rankify-mode-time"><?=htmlspecialchars($duration)?></span>
                            <svg aria-hidden="true" focusable="false" width="13" height="13" viewBox="0 0 16 16" fill="none"><path d="M6 4l4 4-4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </a>
                    <?php endforeach; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
<?php endif; ?>

</div>
<script src="assets/js/filter.js" defer></script><?php include 'footer.php'; ?>
</body>
</html>
