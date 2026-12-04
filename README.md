# Rankify

**Entdecke, was dir wichtig ist – einen Vergleich nach dem anderen.**

[Web-App](https://rankify.tomaschmann.de/) · [Methodik & Quellen](https://rankify.tomaschmann.de/license.php) · [FAQ](https://rankify.tomaschmann.de/faq.php) · [MIT-Lizenz](LICENSE)

Rankify ist eine offene PHP-Webanwendung zur explorativen Priorisierung von Werten, Interessen und weiteren psychologischen Konstrukten. Zwei Karten werden gegenübergestellt; aus den Entscheidungen entsteht eine individuelle Rangfolge. Kein diagnostischer Test.

## Funktionen

| Entdecken | Auswerten | Mitnehmen |
|---|---|---|
| Wissenschaftlich inspirierte Kartensets (DE/EN) | Bradley–Terry, Thurstone, Punkte | PDF-Ergebnisbericht |
| Suche, Sprach- und Größenfilter ab 8 Sets | Adaptive Rangintervalle | APA-orientierter Text, JSON |
| Schnell, ausgewogen, präzise, Top-10, vollständig | Freiwillige Referenzstichprobe | Lokale Bildvorschau und Teilen |
| Hell, Dunkel, Regenbogen, Waldruhe | Kein Benutzerkonto | Freiwilliges Browserprofil |

## Installation

PHP 8.1+ (PDO SQLite, iconv, optional GD für ältere PNG-Downloads), HTTPS und Apache mit aktivierten .htaccess-Regeln. Webroot auf das Projektverzeichnis zeigen lassen. data/ und logs/ für PHP beschreibbar halten und HTTP-Zugriff darauf verweigern. Keine produktiven Datenbanken, Zugangsdaten oder Logs committen. Der PHP-Entwicklungsserver ignoriert .htaccess; nur isoliert lokal einsetzen.

1. Repository klonen und lokal `settings.php.bak` nach `settings.php` kopieren. Echte Kontakt-, Hosting- und Aufbewahrungsangaben ergänzen.
2. Starkes Diagnosepasswort in der lokalen Konfiguration oder `RANKIFY_DEBUG_PASSWORD` setzen. Benutzername: `debug`. Der bekannte Entwicklungswert ist deaktiviert. Optional `RANKIFY_DEBUG_ALLOWED_IPS` setzen; zusätzlich serverseitige Rate-Limits empfehlen sich. Login ist jetzt formularbasiert; kein Authorization-Header notwendig. HTTPS bleibt erforderlich.
3. HTTPS, Session-Cookie, Schreibrechte und E-Mail-Zustellung testen.
4. Regelmäßig per CLI `php scripts/cleanup_tokens.php` und `php scripts/cleanup_reference.php` ausführen; Hostinglogs, Sessions, Backups und Altbestände mit realen Löschfristen konfigurieren.
5. Referenzbeiträge erst nach Datenschutzprüfung und eingerichteter Löschung aktivieren: `$REFERENCE_ENABLED = true;` in settings.php oder `RANKIFY_REFERENCE_ENABLED=1` in der Umgebung. Standardmäßig deaktiviert. Die Datenschutzerklärung enthält bewusst erkennbare Lücken, wenn die realen Angaben fehlen. Besondere Datenkategorien, Rechtsgrundlage der Set-Nutzung, Empfänger, Drittlandtransfers und Aufbewahrung sind vor Livebetrieb zu prüfen.

## Eigene Kartensets

UTF-8, Semikolon als Trennzeichen, eindeutige IDs. Unter `data/bradleyterry/`, `data/thurstone/` oder `data/punkte/` ablegen; Dateiname mit Sprachsuffix `_de.csv` oder `_en.csv`. Die Übersicht erkennt Sets automatisch.

```csv
id;title;subtitle
1;Autonomie;Eigene Entscheidungen treffen.
2;Verbundenheit;Nähe und Austausch erleben.
```

[Wissenschaftliche Grundlagen der neuen Kartensets](KARTENSETS_WISSENSCHAFTLICHE_GRUNDLAGEN_DE.md)

## Auswertungsverfahren

Vollständig: alle eindeutigen Kartenpaare. Bradley–Terry (logistische Linkfunktion) und Thurstone (Probit) verwenden eine Ridge-Regularisierung (lambda = 0,5). Adaptive Modi (2–150 Karten) verwenden Bradley–Terry und feste Budgets von 2n, 5n, 10n bzw. 4n für Top-10, begrenzt auf alle eindeutigen Paare. Ein zufälliger Zyklus verbindet die Karten; weitere Vergleiche maximieren approximativen D-optimalen Informationsgewinn gewichtet mit marginaler Ordnungsentropie. Top-10 gewichtet den geschätzten Grenzbereich heuristisch. Unsicherheit: 400 Ziehungen aus der approximativen gemeinsamen Posteriorverteilung. Keine validierte Genauigkeitsgarantie oder adaptive Abbruchschwelle. Dauer: ca. fünf Sekunden je Vergleich.

Der probabilistische Score entspricht der mittleren modellbasierten Wahrscheinlichkeit, eine andere Karte desselben Sets zu schlagen. Er ist weder eine absolute Merkmalsausprägung noch ein Prozentrang. Die Scores sind ipsativ; Unterschiede zwischen Personen oder Sets sind nur unter engen Bedingungen interpretierbar. Adaptive Rangintervalle sind keine validierten Messfehlerintervalle.

## Empirische Vergleichswerte

Neue freiwillige Beiträge liegen in reference-v2.sqlite. Set-Inhalt, Score-Version und Modus definieren eine Kohorte. Pro pseudonymem Browser-Schlüssel wird je Kohorte höchstens ein Beitrag aufgenommen; keine Personenverifikation, daher verbleiben Mehrfachteilnahme- und Selektionsrisiken. Empirische Prozentränge nutzen die Midrank-Formel 100*(Anzahl kleiner + 0,5*Anzahl gleich)/n. Ab 100 anderen Beiträgen: Mittelwert, Stichproben-SD und Prozentrang je Karte. Eigene Beiträge werden ausgeschlossen. Keine repräsentativen Normen, keine diagnostischen Grenzwerte. Keine Migration von Alt- oder Demodaten. Löschschlüssel und 2-Jahres-Aufbewahrung; Cronjob erforderlich.

## Entwicklung

```sh
php tests/ranking_test.php
php tests/adaptive_test.php
php tests/stability_test.php
php tests/debug_access_test.php
php tests/reference_test.php
```

Vor Deployment zusätzlich PHP-Lint, Browserprüfung, PDF-Rendering, Kontaktversand und Datenschutzkonfiguration kontrollieren.

## Lizenz

MIT für entsprechend lizenzierte Projektbestandteile; Rechte Dritter bleiben unberührt. Siehe [LICENSE](LICENSE) und [Lizenz & Quellen](https://rankify.tomaschmann.de/license.php). Wissenschaftliche Originalinstrumente werden nicht als validierte Tests angeboten.
