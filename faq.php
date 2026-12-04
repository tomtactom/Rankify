<?php require_once __DIR__.'/inc/bootstrap.php';include 'inc/lang.php';include 'navbar.php';
$groups=[
'Entdecken'=>[
'Was kann ich mit Rankify herausfinden?'=>'Welche Werte, Ziele, Interessen oder anderen Präferenzen du innerhalb eines Kartensets relativ höher gewichtest. Das Ergebnis kann als Ausgangspunkt für Entscheidungen und persönliche Exploration dienen.',
'Warum immer nur zwei Karten?'=>'Paarvergleiche machen konkrete Abwägungen sichtbar. Aus vielen einzelnen Entscheidungen entsteht eine geschätzte Reihenfolge.',
'Was, wenn mir beide Karten gleich wichtig sind?'=>'Wähle die Karte, die dich in diesem Moment etwas stärker anspricht. Bei nahezu gleich wichtigen Karten ist eine spätere Veränderung der Rangfolge ganz natürlich.',
'Kann sich mein Ergebnis verändern?'=>'Ja. Präferenzen hängen auch von Situation, Erfahrung und Zeit ab. Wiederholungen können Veränderungen sichtbar machen.'],
'Methodik'=>[
'Welchen Modus wähle ich?'=>'Schnell nutzt wenige Vergleiche, ausgewogen und präzise mehr. Der Top-Modus konzentriert sich auf die oberen Ränge. Vollständig erfasst alle vorgesehenen Paare; bei kleinen Sets können mehrere Modi denselben Umfang haben.',
'Was bedeutet der Prozentwert?'=>'Bei Bradley–Terry und Thurstone ist er die mittlere modellbasierte Wahrscheinlichkeit, dass eine Karte im Vergleich zu den übrigen Karten bevorzugt wird. Er ist weder ein Anteil deiner Persönlichkeit noch ein Prozentrang.',
'Wie sicher ist meine Rangfolge?'=>'Adaptive Modi zeigen modellbasierte Rangintervalle. Enge Abstände und überlappende Intervalle sprechen für vorsichtige Interpretation. Diese Intervalle sind keine empirisch validierten Messfehlerintervalle.',
'Ist das ein psychologischer Test?'=>'Die Karten orientieren sich an wissenschaftlichen Konstrukten. Rankify ist ein exploratives Präferenzinstrument ohne diagnostische Validierung.',
'Wie entstehen Vergleichswerte?'=>'Nur freiwillige, ausdrücklich eingewilligte Beiträge in der neuen Referenzdatenbank werden berücksichtigt, sofern die Erhebung freigeschaltet ist. Vergleichswerte erscheinen ab 100 anderen Beiträgen derselben Kartenversion und desselben Modus. Sie sind nicht repräsentativ.'],
'Meine Ergebnisse'=>[
'Wo bleiben meine Ergebnisse?'=>'Dein laufendes Ranking liegt in einer Server-Sitzung. Im Ergebnisbereich kannst du es gezielt im Browserprofil speichern oder direkt als PDF beziehungsweise JSON herunterladen.',
'Kann ich ein Ergebnis mit anderen teilen?'=>'Ja. Wähle die Anzahl sichtbarer Karten, prüfe die Bildvorschau und nutze die Teilen-Funktion deines Geräts oder lade das PNG herunter. Rankify veröffentlicht dabei nichts automatisch.',
'Kann ich meine Daten löschen?'=>'Im Profil findest du Funktionen zur Verwaltung deiner gespeicherten Ergebnisse.',
'Kann ich die Methode in einer Studie nutzen?'=>'Der Quellcode ist öffentlich. Prüfe für dein Vorhaben die Validität, Nutzungsrechte, Vergleichbarkeit und erforderliche Forschungsethik eigenständig.']];
?><main class="container py-4"><header class="rf-panel"><p class="rf-kicker">Ein paar Entscheidungen, viele Perspektiven</p><h1>Was steckt hinter deinen Prioritäten?</h1><p class="lead">Antworten auf Fragen rund um Rankify, Paarvergleiche, Ergebnisse und deine Daten.</p><a class="btn btn-primary" href="index.php">Ein Kartenset ausprobieren</a></header>
<?php foreach($groups as $title=>$questions): ?><section class="rf-panel"><h2><?=htmlspecialchars($title)?></h2><?php foreach($questions as $q=>$a): ?><details class="rf-faq"><summary><?=htmlspecialchars($q)?></summary><p><?=htmlspecialchars($a)?></p></details><?php endforeach; ?></section><?php endforeach; ?><p><a href="contact.php">Eine andere Frage stellen</a> · <a href="license.php">Wissenschaftliche Quellen entdecken</a></p></main><?php include 'footer.php'; ?></body></html>