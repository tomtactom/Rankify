<?php
require_once __DIR__.'/inc/diagnostics.php';
require_once __DIR__.'/inc/config.php';
ini_set('display_errors', '0');
header('Cache-Control: no-store, private, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
if (!rankifyDiagnosticEnabled()) {
    http_response_code(503);
    exit('Diagnostics disabled: configure ADMIN_PASSWORD in settings.php or settings.php.bak.');
}
if (!rankifyDiagnosticAccessAllowed($_SERVER['REMOTE_ADDR'] ?? '')) {
    http_response_code(403);
    exit('Diagnostics access restricted by the configured IP allowlist.');
}
if ((empty($_SERVER['HTTPS']) || strtolower((string)$_SERVER['HTTPS']) === 'off') && (int)($_SERVER['SERVER_PORT']??0)!==443) {
    http_response_code(403);
    exit('Diagnostics requires HTTPS. Check the webserver HTTPS configuration.');
}
// Form authentication avoids lost Authorization headers on PHP-FPM/Plesk.
require_once __DIR__.'/inc/csrf.php';
$expected=hash('sha256',rankifyDiagnosticPassword());
if($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check();
    if(isset($_POST['logout'])) { unset($_SESSION['rankify_debug_auth']); header('Location: debug-info.php');exit; }
    $now=time(); $attempts=$_SESSION['rankify_debug_attempts']??[];
    $attempts=array_values(array_filter($attempts,static function($t)use($now){return $t>$now-300;}));
    if(count($attempts)>=5) { http_response_code(429);exit('Zu viele Versuche. Bitte später erneut versuchen.'); }
    $u=$_POST['username']??'';$p=$_POST['password']??'';
    if(is_string($u)&&is_string($p)&&hash_equals('debug',$u)&&hash_equals(rankifyDiagnosticPassword(),$p)) {
        session_regenerate_id(true);$_SESSION['rankify_debug_auth']=['hash'=>$expected,'until'=>$now+1800];
        unset($_SESSION['rankify_debug_attempts']);header('Location: debug-info.php');exit;
    }
    $attempts[]=$now;$_SESSION['rankify_debug_attempts']=$attempts;
}
$auth=$_SESSION['rankify_debug_auth']??[];
if(($auth['until']??0)<time()||!hash_equals($expected,(string)($auth['hash']??''))) {
    http_response_code(401);
    ?><!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Rankify Diagnose</title><style>body{font:16px system-ui;max-width:420px;margin:10vh auto;padding:20px}input,button{display:block;width:100%;padding:12px;margin:8px 0 20px;box-sizing:border-box}</style><h1>Rankify Diagnose</h1><?php if($_SERVER['REQUEST_METHOD']==='POST'): ?><p role="alert">Zugangsdaten nicht akzeptiert.</p><?php endif; ?><form method="post" action="debug-info.php"><input type="hidden" name="csrf_token" value="<?=csrf_token()?>"><label>Benutzername<input name="username" autocomplete="username" value="debug" required></label><label>Passwort<input type="password" name="password" autocomplete="current-password" required></label><button>Anmelden</button></form></html><?php exit;
}
function de($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function humanBytes($n) {
    return is_numeric($n) ? number_format($n/1048576, 2, ',', '.') . ' MiB' : 'nicht verfügbar';
}
function accessState($path) {
    return is_dir($path) ? (is_writable($path) ? 'beschreibbar' : 'nur lesbar') : 'fehlt';
}
$root = __DIR__;
$health = [
    'PHP'=>PHP_VERSION, 'PHP-SAPI'=>PHP_SAPI,
    'PHP memory_limit'=>ini_get('memory_limit'), 'PHP max_execution_time'=>ini_get('max_execution_time').' s',
    'Speicher dieses Requests'=>humanBytes(memory_get_peak_usage(true)),
    'Freier Speicherplatz'=>humanBytes(@disk_free_space($root)),
    'Logs-Verzeichnis'=>accessState($root.'/logs'),
    'Data-Verzeichnis'=>accessState($root.'/data'),
    'Session-Handler'=>ini_get('session.save_handler'),
    'Session-Gültigkeit (GC)'=>ini_get('session.gc_maxlifetime').' s',
    'SQLite-Datei'=>is_file(DB_FILE) ? humanBytes(@filesize(DB_FILE)) : 'noch nicht angelegt',
    'PDO SQLite'=>extension_loaded('pdo_sqlite') ? 'aktiv' : 'fehlt',
    'GD (PNG-Export)'=>extension_loaded('gd') ? 'aktiv' : 'fehlt',
    'iconv (PDF-Export)'=>extension_loaded('iconv') ? 'aktiv' : 'fehlt',
    'OPcache'=>function_exists('opcache_get_status') && @opcache_get_status(false) ? 'aktiv' : 'inaktiv / nicht verfügbar',
];
$health['SQLite-Leseprüfung'] = 'nicht verfügbar';
if (extension_loaded('pdo_sqlite') && is_file(DB_FILE)) {
    try {
        $pdo = new PDO('sqlite:'.DB_FILE, null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA query_only=ON');
        $pdo->exec('PRAGMA busy_timeout=1000');
        $health['SQLite-Leseprüfung'] = $pdo->query('SELECT 1')->fetchColumn() == 1 ? 'erreichbar' : 'Fehler';
        $health['SQLite-Journalmodus'] = $pdo->query('PRAGMA journal_mode')->fetchColumn();
        $health['SQLite-Version'] = $pdo->query('SELECT sqlite_version()')->fetchColumn();
        $health['Ergebnissätze (gesamt)'] = $pdo->query('SELECT COUNT(*) FROM results')->fetchColumn();
    } catch (Throwable $e) {
        $health['SQLite-Leseprüfung'] = 'Fehler / Tabelle fehlt';
    }
}
$sets = [];
foreach (['punkte','thurstone','bradleyterry'] as $model) {
    $files = glob($root.'/data/'.$model.'/*.csv') ?: [];
    $valid = 0; $invalid = 0;
    foreach ($files as $file) {
        $fp = @fopen($file, 'rb');
        if (!$fp) { $invalid++; continue; }
        $header = fgetcsv($fp, 0, ';', '"', '');
        $ids = []; $bad = !is_array($header) || count($header) !== 3;
        if (!$bad) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
            $bad = $header !== ['id','title','subtitle'];
        }
        while (($row = fgetcsv($fp, 0, ';', '"', '')) !== false) {
            if ($row === [null]) continue;
            if (count($row) !== 3 || trim($row[0]) === '' || trim($row[1]) === '' || isset($ids[$row[0]])) { $bad = true; continue; }
            $ids[$row[0]] = true;
        }
        fclose($fp);
        if ($bad || count($ids)<2) $invalid++; else $valid++;
    }
    $sets[$model] = [$valid, $invalid];
}
$events = rankifyDiagnosticTail(100);
$errors = count(array_filter($events, static function ($e) { return in_array($e['event'], ['php_error','php_fatal','db_error','invalid_comparison'], true); }));
?>
<!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="refresh" content="3"><title>Rankify – Live-Diagnose</title>
<style>
:root{color-scheme:light dark}body{font:15px/1.5 system-ui,sans-serif;max-width:1150px;margin:32px auto;padding:0 18px}h1{font-size:28px;margin-bottom:4px}h2{font-size:19px;margin-top:30px}p{color:gray}table{border-collapse:collapse;width:100%;margin-bottom:20px}th,td{text-align:left;padding:8px 10px;border-bottom:1px solid #8885;overflow-wrap:anywhere}th{font-weight:600}small{color:gray}.scroll{overflow:auto}.metrics{display:flex;gap:14px;flex-wrap:wrap}.metric{border:1px solid #8886;border-radius:10px;padding:12px 20px;min-width:130px}.metric b{display:block;font-size:26px}.error{color:#d66b55}code{font-size:13px}
</style></head><body>
<form method="post"><input type="hidden" name="csrf_token" value="<?=csrf_token()?>"><button name="logout" value="1">Abmelden</button></form><h1>Rankify – Live-Diagnose</h1><p>Automatische Aktualisierung alle 3 Sekunden · <?=de(gmdate('Y-m-d H:i:s'))?> UTC · Nur technische Metadaten</p>
<div class="metrics"><div class="metric"><small>Ereignisse (letzte 100)</small><b><?=count($events)?></b></div><div class="metric"><small>Fehler / Auffälligkeiten</small><b><?=de($errors)?></b></div><div class="metric"><small>Loggröße</small><b><?=de(humanBytes(@filesize(rankifyDiagnosticPath())))?></b></div></div>
<h2>Systemstatus</h2><table><tbody><?php foreach ($health as $label=>$value): ?><tr><th><?=de($label)?></th><td><?=de($value)?></td></tr><?php endforeach; ?></tbody></table>
<h2>Kartensets</h2><table><thead><tr><th>Algorithmus</th><th>Gültig</th><th>Fehlerhaft</th></tr></thead><tbody><?php foreach($sets as $model=>$counts): ?><tr><td><?=de($model)?></td><td><?=de($counts[0])?></td><td><?=de($counts[1])?></td></tr><?php endforeach; ?></tbody></table>
<h2>Live-Ereignisprotokoll</h2><p>Neueste zuerst. Fehlertexte und personenbezogene Daten bleiben bewusst ausgeschlossen. Details stehen gegebenenfalls im geschützten PHP-Fehlerprotokoll des Hostings.</p>
<div class="scroll"><table><thead><tr><th>Zeit (UTC)</th><th>Ereignis</th><th>Seite / Datei</th><th>HTTP / Fehlercode</th><th>Millisekunden</th><th>Peak KiB</th></tr></thead><tbody>
<?php foreach($events as $event): ?><tr><td><?=de($event['time'])?></td><td><?=de($event['event'])?></td><td><?=de(($event['page']??'').' '.($event['file']??'').(isset($event['line'])?':'.$event['line']:''))?></td><td><?=de($event['status']??$event['severity']??'')?></td><td><?=de($event['duration_ms']??'')?></td><td><?=de($event['peak_kib']??'')?></td></tr><?php endforeach;?>
<?php if (!$events): ?><tr><td colspan="6">Noch keine Ereignisse erfasst.</td></tr><?php endif; ?>
</tbody></table></div></body></html>
