# Rollen und Rechte in Web und Flutter · Runde 39

15.12.2026 · T33-07, T33-21, T35-04 und T35-12 · Lokal mit getrennten Konten, SQLite und unterbundenen Außenaufrufen. Keine Änderung der Rollenregeln.

## Fehlerbild und Korrektur

In einem PHP-Prozess kann die Registrierung durch die verwendete Rechtebibliothek dazu führen, dass die Zuordnung einer Rolle Berechtigungen als Basismodell lädt. Eine Callback-Funktion verlangte das speziellere Anwendungsmodell. Beide getrennten Aufrufe von `/admin/roles-permissions` und `/api/v1/admin/platform` endeten vor der Korrektur im Test mit HTTP 500. Das reproduziert einen konkreten Laufzeitfehler. Ob die betreffende Reihenfolge der Registrierung auch in Produktion vorkam, ist unbekannt.

Die [Rolle](../../app/Models/Role.php) liest jetzt die gemeinsamen Felder beider Modellvarianten. Der [Katalog](../../app/Support/AdminRoleCatalog.php) gewinnt aus den vorhandenen Rechten des angemeldeten Kontos, geschützten Rollen und der aktuellen Belegung die zulässigen Aktionen. Auch die Auswahl einer ganzen Gruppe oder aller Rechte in der Webansicht berücksichtigt die Einschränkungen. Die Prüfung beim tatsächlichen Schreiben bleibt Aufgabe des Servers. Die Anzeige allein gewährt keine Rechte.

* Eine delegierte Verwaltungskraft kann im Web eine erlaubte Rolle bearbeiten. Geschützte Rechte sind erkennbar. Für bereits zugewiesene Rollen entfällt die Löschaktion. Das Anlegen neuer Berechtigungen steht weiterhin dem Super-Admin zur Verfügung.
* Der Wechsel der Rolle fragt bei ungespeicherten Rechten oder Beschreibungen nach. Wer abbricht, behält die Eingaben. Die Zuordnung von Nutzern lädt den Zähler neu, ohne allein dadurch die aktuelle Eingabe zurückzusetzen.
* In Flutter öffnet die Schaltfläche für Berechtigungen die komplette Liste einschließlich vorhandener Beschreibungen. In der bisherigen Übersicht fehlten Einträge nach dem fünften Recht bei geschützten Rollen. Nicht wählbare Einträge bleiben gesperrt. Die neuen Auswahlhinweise benötigen die aktualisierte Serverantwort.

## Verbundener Test

Der [Browserfall T33-07](../../tests/Browser/role-lists-live.spec.mjs) öffnet eine geschützte Rolle mit sieben Rechten und einem langen ungetrennten Namen, wechselt zu einer zugewiesenen eigenen Rolle und verwirft den angefragten Rollenwechsel. Nach „Alle“ sendet der Test genau das eine zulässige Recht an den Server. Er prüft die gespeicherte Beschreibung und Auswahl nach einem vollständigen Neuladen. Das [Flutter-Widget](../../mobile/airmius_mobile/test_qa/role_lists_bridge_test.dart) meldet sich mit demselben Konto über die lokale API an und liest die geänderte Rolle sowie das siebte geschützte Recht. Die erzeugten Konten haben ausschließlich synthetische Daten.

Drei erfolgreiche Paare mit Edge bei 1440 × 900, 768 × 1024 und 390 × 844. Flutter jeweils bei 390 × 844. Zusammen mit [T33-21](admin-lists-r39.md) waren es sechs bestandene Prüfungen in 2,4 Minuten. Die acht Fälle in `test/native_admin_parity_test.dart` prüfen zusätzlich die Auswahlsperre unter 130 Prozent Schriftgröße und die Abgrenzung der Fachbereiche. Die 60 gezielten Laravel-Tests mit 604 Assertions umfassen die Seitenaufrufe und Rollenzuordnung. Die Tests liegen auch im Gesamtlauf.

## Wiederholung

Im vorbereiteten lokalen Testarbeitsbaum mit PHP 8.4, Composer-Abhängigkeiten, Node, Edge, installiertem Flutter-SDK, gesetztem `FLUTTER_ROOT` und passendem `PUB_CACHE`. Keine produktive Umgebungsdatei oder zwischengespeicherte Produktkonfiguration verwenden. Das Profil verwendet ausschließlich Loopback, getrennten Speicher unter `tmp/browser-qa-role-lists`, Testmailer und erzeugte Zugangsdaten.

```powershell
$env:CI = 'true'
$env:AIRMIUS_QA_ROLE_LISTS = '1'
node scripts/browser-qa.mjs --role-lists setup
node --max-old-space-size=6144 node_modules/vite/bin/vite.js build --mode browser-qa --outDir tmp/browser-qa-role-lists/public/browser-qa-build
node node_modules/@playwright/test/cli.js test -c playwright.admin-lists.config.mjs --max-failures=1
```

Der direkte Verbundlauf fand auf Deutsch statt. Die Fremdsprachen wurden hier nicht einzeln durchgeklickt. Ein echtes Mobilgerät und eine Produktionssitzung waren nicht beteiligt. Die offenen Fragen zur erstmaligen Aktivierung von Trainer- und Vereinsrollen bleiben davon getrennt.
