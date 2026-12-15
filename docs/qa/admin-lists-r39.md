# T33-21 · Verwaltungslisten für Trainer- und Sponsoranträge

Stand 15.12.2026, Runde 39 im Arbeitsbaum `chat-upload-hotfix`. Ergänzung zu [Admin-Listen](admin-list-parity.md), [Modul 19](module-19.md) und zum Webnachweis für T33-08.

## Abgleich und Korrekturen

Der ältere Listeneintrag nennt „Suche, Status“ für die zusammengefasste Gruppe. Im Ausgangsstand von `AccountRoleApplicationController` wertete nur die Webliste die Namens- und E-Mail-Suche aus. Die API verwarf den Suchbegriff, behandelte die Sponsor-ID anders als die Trainer-ID und sortierte gleiche Zeitpunkte ohne verlässliche zweite Sortierspalte. Die Flutter-Liste hatte keine Suche und mischte erledigte Karten dauerhaft in ältere Ergebnisse ein.

* Beide Listen suchen jetzt serverseitig nach Name oder E-Mail. Die Webansicht und die API unterstützen offen, bearbeitet, alle, freigegeben, abgelehnt und bei Sponsoren zurückgezogen. „Bearbeitet“ umfasst wie zuvor alle nicht offenen Anträge einschließlich zurückgezogener. Die Seitengröße bleibt bei 25 im Web und 30 in der App. Ohne Filter zeigt das Web vorrangig offene Anträge und die API weiter alle. Datum und ID bestimmen die Reihenfolge. Eine weggefallene letzte Seite führt zur letzten belegten Seite.
* Das Web zeigt auch Qualifikation und Erfahrung bzw. Interessen und Ziele. Die App akzeptiert leere Antragsdetails, die Laravel als leere Liste liefert, und lädt nach der Entscheidung die echte Trefferliste erneut. Das ältere lokale Überschreiben des Status konnte erledigte Anträge weiterhin im offenen Filter zeigen.
* Die beiden Entscheidungsmethoden prüften vorab nur, ob der Antrag einer der beiden Arten angehörte. Aufruf und Antragsart müssen jetzt zusammenpassen. Eine fremde Antragsart liefert für Freigabe und Ablehnung HTTP 404. `system.manage`, die bisherigen Regeln zur Eigenfreigabe und die Produktregeln der beiden Rollen bleiben unverändert.
* Der Test für Sponsor-Verweise scheiterte zunächst an der Listenadresse ohne ID. Bei vorhandener positiver Antrags-ID führt die Adminbenachrichtigung für Neuantrag und Rücknahme jetzt in beiden Clients zum konkreten Datensatz. Ohne ID bleibt der Listeneinstieg erhalten. Eine ID der anderen Antragsart ergibt keine Treffer.

## Verbundener Ablauf

Jede Breite verwendet ein eigenes Konto mit direktem `system.manage` sowie eine eigene Testgruppe mit 151 offenen Traineranträgen, 151 offenen Sponsoranträgen und einer Rücknahme. Die offenen Anträge haben gleiche Zeitstempel. Ein Testnutzer hat beide offenen Anträge, vorläufigen Trainerzugang und noch keinen Sponsorzugang.

1. Edge sucht die Gruppe in beiden Listen und blättert jeweils von Seite 1 bis 7. Nach Neuladen ist derselbe älteste Antrag mit der passenden Qualifikation bzw. dem Förderziel zu sehen. Nach Ablehnung des Trainerantrags mit Notiz schrumpft die offene Liste von 151 auf 150 und zeigt 6/6. Unter „Abgelehnt“ bleibt die Notiz sichtbar. Der zurückgezogene Sponsor-Antrag hat keine Entscheidungsschaltflächen. Zusätzlich werden „Bearbeitet“, leere Suche, Rücksetzen und die direkte Einzelansicht geprüft.
2. Flutter meldet dasselbe Prüfkonto getrennt an. Es blättert durch die 150 verbliebenen Traineranträge, scrollt zum ältesten offenen Treffer und prüft die Webentscheidung samt Notiz über „Bearbeitet“ und über die Einzel-ID. In der Sponsorliste erreicht es den ältesten offenen Treffer auf Seite 6 und gibt ihn mit Notiz frei. Der offene Filter zeigt danach 150 Treffer und 5/5. Die App prüft die Freigabe, Namens- und E-Mail-Suche, Nulltreffer, Rücksetzen sowie Einzellinks zu Freigabe und Rücknahme.
3. Der isolierte Prüfhelfer kontrolliert beide Entscheidungen mit prüfender Person und Zeitpunkt. Der geprüfte Nutzer hat die vorläufige Trainerrolle verloren und die Sponsorrolle samt verifizierter Organisation erhalten. Für die beiden Entscheidungen sind insgesamt genau zwei interne Statusbenachrichtigungen vorhanden. Der Helfer entzieht ausschließlich dem dafür erzeugten Prüfkonto das Verwaltungsrecht. Aktualisieren in der App und Neuladen im Browser müssen danach jeweils mit 403 enden und die alten Treffer ausblenden.

## Wiederholung

Der erste Nachweis erfolgte im lokalen Spiegel `tmp/qa39lists`. Der abschließende Test wiederholte den Ablauf mit dem integrierten Runner und dem vollständigen Web-Build unter `tmp/browser-qa-role-lists`. Die Schritte für den Start und alle sechs verbundenen Fälle stehen im [Prüfprotokoll der Rollenverwaltung](role-catalog-r39.md). Die lokale Datenbank und die Ablage sind von den anderen Fachprüfungen getrennt. Der Runner erlaubt auf `127.0.0.1:45184` nur die Prüfbefehle dieses Profils. Die App prüft beide lokalen Testheader vor der Anmeldung.

```powershell
$env:TEST_TOKEN='recruiting-r39lists'
$env:AIRMIUS_QA_ROLE_LISTS='1'
node node_modules/@playwright/test/cli.js test -c playwright.admin-lists.config.mjs --grep T33-21

# Separate Laravel-Testumgebung, eigene APP_KEY, APP_ENV=testing, SQLite :memory:, Mail und Cache im Speicher
php -d memory_limit=768M vendor/phpunit/phpunit/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --filter '/AdminRoleApplicationListTest|RoleApplicationTest|TrainerReviewDeliveryTest|test_review_queue_filters_on_the_server_and_a_direct_link_never_opens_other_applications|test_native_trainer_review_uses_existing_review_rules|test_sponsor_application_notifications_open_the_correct_web_and_mobile_screens/' tests/Feature/AdminRoleApplicationListTest.php tests/Feature/RoleApplicationTest.php tests/Feature/TrainerReviewDeliveryTest.php tests/Feature/AdminManagementBoundaryTest.php tests/Feature/MobilePlatformAdminApiTest.php tests/Feature/NotificationRoutingContractTest.php

Set-Location mobile/airmius_mobile
flutter test --no-pub --concurrency=1 test/admin_role_applications_list_test.dart test/admin_reload_test.dart test/trainer_notification_routing_test.dart test/widget_test.dart --name 'sponsor links keep|application review refetches|admin trainer-applications reloads|trainer link opens|API response preserves trainer|native admin trainers'
dart analyze lib/core/airmius_api_client.dart lib/core/airmius_deep_links.dart lib/navigation/airmius_deep_link_navigator.dart lib/screens/admin_trainer_applications_screen.dart test_qa/role_lists_bridge_test.dart test/admin_role_applications_list_test.dart
```

## Ergebnis und Grenzen

* Alle drei Endprüfungen in Edge bestanden bei 1440 × 900, 768 × 1024 und 390 × 844 mit jeweils demselben Prüfkonto in Flutter bei 390 × 844. In den ersten beiden Ansätzen musste der Flutter-Test zum letzten nicht sichtbaren Eintrag scrollen bzw. die ID an der sichtbaren Antragskarte statt über einen typabhängigen Suchschlüssel prüfen. Alle Endprüfungen liefen mit neu erzeugten Testgruppen.
* PHP 8.4.27 mit PHPUnit 11.5.56, 19/19 und 316 Assertions. Geprüft sind auch die beidseitige Abweisung eines unpassenden Antragstyps mit 404 vor einer Entscheidung, 403 für Antragstellende ohne Verwaltungsrecht und frühere Prüfberechtigte, unveränderte Rollen, Direktaufrufe und ältere Verträge. Beim PHP-Start erschienen zwei Hinweise zu veralteten Session-Einstellungen.
* Sechs zusätzliche Flutter-Tests bestanden, darunter Wiederholung nach Ladefehler, große Schrift, leere Detaildaten, Statuswechsel in der letzten Seite und beide Direktlinkarten. Die gezielte Analyse der sechs Dart-Dateien war ohne Befund. Für den älteren Trainer-Linktest war zusätzlich `tool/check_trainer_application_links.dart` in die temporäre Kopie zu übernehmen.
* Deutschsprachige Bedienung auf lokalen Testdaten, Flutter mit echtem HTTP-Transport und Widget-Renderer. Kein installiertes Mobilgerät, keine echte Zustellung, keine externen Dienste. Interne Entscheidungsbenachrichtigungen wurden in SQLite kontrolliert. Sponsor-Einstiege wurden über die erzeugten URL-Formate und die Normalisierung geprüft, kein Antippen einer zugestellten Push-Nachricht. Keine gesonderte Abnahme von RTL oder fremdsprachigen Oberflächen. Keiner der beiden Listeneinstiege bietet einen Listenexport.
* T33-21 bleibt als Sammelfall teilweise belegt. Dieser Durchlauf ergänzt die beiden Antragslisten und T33-08. T15-01 und T17-01 treffen separate Produktentscheidungen und werden durch diese Prüfung nicht geändert. Die umgekehrten Entscheidungen wurden nicht erneut als durchgehendes Web-App-Paar ausgeführt.
