<?php
require_once __DIR__.'/inc/bootstrap.php';
include 'inc/lang.php';
if (file_exists('settings.php')) {
    include 'settings.php';
} else {
    include 'settings.php.bak';
}
include 'inc/email.php';
include 'inc/config.php';
$robots = 'noindex,nofollow';
require_once __DIR__.'/inc/session_handler.php';
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
require __DIR__.'/scripts/cleanup_tokens.php';
include 'inc/csrf.php';
$sent = false;
$error = '';
$stage = '';

// Bestätigungslink
if (isset($_GET['confirm'])) {
    $token = is_string($_GET['confirm']) && preg_match('/^[a-f0-9]{32}$/D',$_GET['confirm']) ? $_GET['confirm'] : 'invalid';
    $file = __DIR__.'/data/contact/'.$token.'.json';
    if (file_exists($file)) {
        $data = json_decode(file_get_contents($file), true);
        if (is_array($data) && ($data['time']??0)>time()-86400) {
            $body  = '<p><strong>Name:</strong> '.htmlspecialchars($data['name']).'</p>';
            $body .= '<p><strong>Email:</strong> '.htmlspecialchars($data['email']).'</p>';
            $body .= '<p>'.nl2br(htmlspecialchars($data['message'])).'</p>';
            if(send_email($ADMIN_EMAIL, t('contact_admin_subject'), $body)){unlink($file);$sent=true;$stage='confirmed';} else $error='Die Nachricht konnte nicht zugestellt werden.';
        }
    }
    if (!$sent) $error = t('contact_error_token');
}

// Formularversand
if (!$sent && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = is_string($_POST['name']??null)?trim($_POST['name']):'';
    $email = is_string($_POST['email']??null)?trim($_POST['email']):'';
    $msg = is_string($_POST['message']??null)?trim($_POST['message']):'';
    $captcha = intval($_POST['captcha'] ?? 0);
    if ($captcha !== ($_SESSION['captcha_result'] ?? -1)) {
        $error = t('contact_error_captcha');
    } elseif ($name && $email && $msg && strlen($name)<=200 && strlen($email)<=254 && strlen($msg)<=8000 && time()-($_SESSION['contact_last']??0)>60) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = t('contact_error_fill');
        } else {
        $token = bin2hex(random_bytes(16));
        @mkdir(__DIR__.'/data/contact', 0700, true);
        $written=file_put_contents(__DIR__.'/data/contact/'.$token.'.json', json_encode([
            'name'=>$name,'email'=>$email,'message'=>$msg,'time'=>time()
        ]),LOCK_EX);
        if($written!==false) @chmod(__DIR__.'/data/contact/'.$token.'.json',0600);
        $link = BASE_URL.'/contact.php?confirm='.$token;
        $body = langf(t('contact_email_body'), $link);
        if($written!==false && send_email($email,t('contact_email_subject'),$body)){$_SESSION['contact_last']=time();$sent=true;$stage='waiting';}else{@unlink(__DIR__.'/data/contact/'.$token.'.json');$error='Versand nicht möglich. Bitte versuche es erneut.';}
        }
    } else {
        $error = t('contact_error_fill');
    }
}

// Captcha erstellen
if (!isset($_SESSION['captcha_result']) || $_SERVER['REQUEST_METHOD']==='POST' || $sent) {
    $a = random_int(1,9); $b = random_int(1,9);
    $_SESSION['captcha_result'] = $a + $b;
    $_SESSION['captcha_question'] = "$a + $b = ?";
}
include 'navbar.php';
?>
<div class="container py-4">
  <header class="rf-panel"><p class="rf-kicker">Feedback und Austausch</p><h1><?=t('contact_title')?></h1><p>Eine Frage zur Methode, ein technischer Fehler oder eine Idee für ein Kartenset? Beschreibe dein Anliegen. Bei Fehlern helfen Browser, Gerät und betroffene Seite – ohne vertrauliche Ergebnisdaten.</p><p><a href="faq.php">Häufige Fragen</a> · <a href="privacy.php">Datenschutz</a></p></header>
  <p class="lead"><?=t('contact_intro')?></p>
  <?php if($sent): ?>
    <?php if($stage=='waiting'): ?>
      <div class="alert alert-success"><?=t('contact_waiting')?></div>
    <?php else: ?>
      <div class="alert alert-success"><?=t('contact_sent')?></div>
    <?php endif; ?>
  <?php else: ?>
    <?php if($error): ?><div class="alert alert-danger"><?=$error?></div><?php endif; ?>
    <form method="post" class="rf-panel">
      <input type="hidden" name="csrf_token" value="<?=csrf_token()?>">
      <div class="mb-3">
        <label for="name" class="form-label"><?=t('contact_label_name')?></label>
        <input type="text" class="form-control" id="name" name="name" maxlength="100" autocomplete="name" required>
      </div>
      <div class="mb-3">
        <label for="email" class="form-label"><?=t('contact_label_email')?></label>
        <input type="email" class="form-control" id="email" name="email" maxlength="254" autocomplete="email" required>
      </div>
      <div class="mb-3">
        <label for="message" class="form-label"><?=t('contact_label_message')?></label>
        <textarea class="form-control" id="message" name="message" rows="6" maxlength="4000" required></textarea>
      </div>
      <div class="mb-3">
        <label for="captcha" class="form-label"><?=$_SESSION['captcha_question']?></label>
        <input type="number" class="form-control" id="captcha" name="captcha" required>
      </div>
      <p class="small">Nach dem Absenden erhältst du einen Bestätigungslink per E-Mail. Unbestätigte Nachrichten verfallen nach 24 Stunden. Bitte keine sensiblen personenbezogenen Daten eingeben.</p><button type="submit" class="btn btn-primary"><?=t('contact_send')?></button>
    </form>
  <?php endif; ?>
</div>
<?php include 'footer.php'; ?>
</body>
</html>
