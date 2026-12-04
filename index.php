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
  var isMuted = localStorage.getItem('musicMuted') === 'true';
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
<audio id="bgmusic" src="assets/audio/background.mp3" autoplay loop></audio>
<?php
$background_audio = true; // Hiermit kann man den Mute-Button ausblenden (auf false)
include 'navbar.php';
?>

<div class="container py-4">

    <h1 class="mb-4"><?=t('sets_overview')?></h1>
    <p class="lead"><?=t('index_intro')?></p>

    <?php if(empty($kartensets)): ?>
        <div class="alert alert-warning"><?=t('error_no_set')?></div>
    <?php else: ?>
        <div class="cardset-list mb-4">
        <?php foreach($kartensets as $set): ?>
            <div class="cardset">
                <div class="cardset-title"><?=htmlspecialchars($set['displayname'])?></div>
                <div class="cardset-meta mb-2">
                    <span class="modell-badge"><?=ucfirst($set['modell'])?></span>
                    <?php if($set['langcode']): ?>
                        <span class="lang-badge"><?=strtoupper($set['langcode'])?></span>
                    <?php endif; ?>
                </div>
                <div class="rankify-duration">
                    <?=htmlspecialchars(t('estimated_duration'))?>: <?=htmlspecialchars(rankifyEstimatedDuration($set['card_count'], getLanguage()))?>
                </div>
                <?php $setUrl='compare.php?set='.urlencode($set['modell'].'/'.$set['filename']); ?>
                <?php if(rankifyAdaptiveSupported($set['card_count'])): ?>
                    <div class="rankify-mode-list mt-3">
                    <?php foreach(['quick','balanced','precise','top10'] as $mode): ?>
                        <a class="btn <?=$mode==='balanced'?'btn-primary':'btn-outline-primary'?> rankify-mode-link" href="<?=htmlspecialchars($setUrl.rankifyModeSuffix($mode))?>">
                            <span><?=htmlspecialchars(t('adaptive_'.$mode))?></span>
                            <small><?=htmlspecialchars(rankifyDurationForPairs(rankifyAdaptiveBudget($set['card_count'],$mode),getLanguage()))?></small>
                        </a>
                    <?php endforeach; ?>
                    </div>
                    <small class="d-block mt-2"><?=htmlspecialchars(t('adaptive_model_note'))?></small>
                <?php endif; ?>
                <a href="<?=htmlspecialchars($setUrl)?>" class="btn btn-outline-secondary btn-cardset">
                    <?=htmlspecialchars(t('adaptive_full'))?>
                </a>
            </div>
        <?php endforeach; ?>
        </div>
<?php endif; ?>

</div>
<?php include 'footer.php'; ?>
</body>
</html>
