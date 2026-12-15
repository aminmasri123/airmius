# Support-Postfach in Web und Flutter · Runde 40

Stand 15.12.2026 im lokalen Arbeitsbaum `chat-upload-hotfix`. Ergänzung zu [Runde 32](admin-list-parity.md), Fälle T33-21 und T36-11.

## Befunde und Korrekturen

Der Nachweis aus Runde 32 belegt Umblättern und den Statusfilter. In der Flutter-Verwaltung ersetzte „Überfällig“ bislang den Status. Die Webfilter für Priorität, Kategorie und Verein fehlten in der App. Für den Betreff und die Ticketnummer fehlte im Verwaltungspostfach beider Oberflächen ein Suchweg.

* `GET /api/v1/admin/support/tickets` beschränkt `query` auf höchstens 120 Zeichen. Die Suche vergleicht den Betreff auf einen enthaltenen Text oder sucht bei `#123` die exakte Nummer. Sie greift erst nach der Eingrenzung des Postfachs und der zulässigen Vereine. Die Zeichen `%`, `_` und `!` werden als Suchtext behandelt. Nachrichten, interne Notizen und anfragende Personen sind keine Suchfelder. Suchbegriff, Gesamtzahl der Treffer und Seite beziehen sich auf dieselbe Auswahl. Die SLA-Übersicht beschreibt weiter das gesamte berechtigte Postfach.
* Web und Flutter bieten die Suche mit Gesamtzahl an. Flutter kombiniert Status, Priorität, Kategorie, Verein und Fälligkeit. Filteränderungen starten auf Seite eins. Im Detail bleibt die Rückkehr zur Trefferseite erhalten. Die App zeigt die Ticketnummer und die übersetzte Kategorie an.
* Im verbundenen Test lief die Postfachauswahl auf 390 Pixeln mit der deutschen Beschriftung um 11 Pixel über. Die Auswahlfelder nutzen jetzt den verfügbaren Platz und lassen Zeilenumbrüche zu. Ein Widget-Test reproduzierte zudem einen sehr frühen HTTP 403 vor dem nächsten Flutter-Frame und eine fehlende Rückkehr vom entzogenen Vereinsfilter. Die App zeigt die Ablehnung, entfernt die Liste und bietet bei entsprechender Auswahl das Zurücksetzen der Filter an. Bei einer verweigerten Änderung laden beide Clients die berechtigte Liste neu. Rollen und Rechte blieben unverändert.

## Verbundener Ablauf

Pro Breite wurde ein neuer Bearbeiter mit je einem Schreib- und einem Leseverein angelegt. Seine beiden getrennten Sitzungen verwenden dieselben synthetischen Datensätze in Laravel. Unter 110 Tickets waren 108 sichtbar. Je ein Ticket eines weiteren Vereins und ein vertraulicher Fall blieben verborgen.

1. Edge öffnet `/support?tab=operations`, filtert nach „Rückfrage“ samt Testkennung, offen, normal, Technik, Verein und überfällig. 102 Treffer zu je 25 pro Seite. Bis Seite 5 blättern und den ältesten Treffer öffnen. Verlauf lesen, schließen und ohne Filterverlust den Status auf „In Bearbeitung“ setzen. Übrig bleiben 101 Treffer, einer auf Seite 5.
2. Zurücksetzen und über `#Nummer` den gespeicherten Stand prüfen. Die beiden nicht zugänglichen Nummern liefern jeweils null Treffer. Im Leseverein ist das Statusfeld gesperrt, Speichern fehlt und ein direkter PATCH auf die Priorität ergibt 403.
3. Der echte Flutter-Client meldet dasselbe Testkonto separat an. Das Widget prüft jeden kombinierten Filter auf den Folgeseiten, öffnet den jetzt ältesten offenen Fall und kehrt über die Zurück-Schaltfläche zum identisch gefilterten und neu geladenen Postfach zurück. Eine Statusänderung leert Seite 5. Der Server liefert Seite 4 von 4 mit insgesamt 100 Treffern. Der Webstand ist per Nummer sichtbar. Die App prüft beide leeren Ergebnisse, das fehlende Bearbeitungssymbol und einen verweigerten Schreibversuch im Leseverein.
4. Die isolierte Fixture prüft beide Statusänderungen und die unveränderte Priorität im Leseverein. Sie deaktiviert nur die beiden eigens erzeugten Rollen dieses Testkontos. App-Aktualisierung und Webabruf liefern 403. Nach Neuladen bleiben keine alten Tickets im jeweiligen Postfach sichtbar.

## Reproduktion

Windows, PHP 8.4 mit SQLite, lokales Edge und lokales Flutter-SDK. PHP, Node und Flutter sind im Pfad, `FLUTTER_ROOT` verweist auf das SDK und die Abhängigkeiten sind installiert. Keine anderen Flags für die administrativen Listen setzen. Für den verbundenen Lauf einen separaten, frischen QA-Ordner verwenden.

```powershell
$env:TEST_TOKEN = 'r40support'
node scripts/browser-qa.mjs --support-lists setup
node --max-old-space-size=6144 node_modules/vite/bin/vite.js build --mode browser-qa --outDir tmp/browser-qa-support-lists/public/browser-qa-build
$env:AIRMIUS_QA_SUPPORT_LISTS = '1'
node node_modules/@playwright/test/cli.js test -c playwright.admin-lists.config.mjs --max-failures=1
```

Der Runner startet nur auf `127.0.0.1:45185`. Beide Clients prüfen vor der Anmeldung die Kennungen `isolated-sqlite` und `support-lists`. Die Fixture verlangt SQLite im QA-Ordner und den Mail-Fake. Die verbundenen Tests nutzen standardmäßig das Flutter-Projekt in `mobile/airmius_mobile`. Für diesen parallelen Lauf wurde mit `AIRMIUS_QA_SUPPORT_MIRROR=1` eine lokale Kopie gleicher Quellen mit vorbereiteten Abhängigkeiten unter `tmp/browser-qa-support-lists/mobile` verwendet. Alle Daten wurden lokal erzeugt. Kein realer Versand, keine Antwort an einen Anfragenden und keine externe Zustellung.

* Die beiden neuen Laravel-Fälle waren vor der Korrektur rot. Anschließend bestanden **42 Tests mit 1.039 Assertions** mit PHPUnit, `--do-not-cache-result`, `APP_ENV=testing`, SQLite `:memory:` und eigenem Testtoken. Auswahl in `tests/Feature` waren `SupportInboxFilterTest`, `SupportTicketApiTest`, `SupportTicketLifecycleTest`, `SupportCenterWebTest` und `AdminListParityTest::test_support_focus_preserves_the_page_boundary_and_respects_the_filtered_inbox`. Darin auch Fokus auf Seite 5, Konfliktausschluss, unberechtigter Abschluss, überlange Suche und maskierte Sonderzeichen.
* In einer zweiten Flutter-Kopie bestanden **17/17** mit `flutter test --no-pub --concurrency=1 test/admin_support_pagination_test.dart test/support_ticket_lifecycle_test.dart test/support_inbox_notification_test.dart test/admin_reload_test.dart`. `dart analyze` meldete in API-Client, Postfach, Widget-Test und Brückentest keine Probleme.
* **3/3 verbunden bestanden** in 2,4 Minuten. Edge verwendete 1440 × 900, 768 × 1024 und 390 × 844. Die Flutter-Widgets liefen auf der jeweiligen Breite mit Höhe 900 gegen denselben Laravel-Server. Der isolierte Vite-Build war erfolgreich.

## Laufzeiten und Umfang

Das Web misst von Beginn der Aktion einschließlich der Playwright-Bedienung bis zur geprüften Anzeige. Beim ersten Aufruf ist die Seitennavigation enthalten. Pro Breite wurden zwölf Listenaktionen und eine Detailöffnung gemessen. Volle Weblisten mit je 25 Tickets enthielten 31.361–31.461 Byte unkomprimiertes JSON.

| Breite | Erster Aufruf | Kombination anwenden | Vier Folgeseiten, jeweils | Verlauf öffnen | Speichern und neu laden |
| --- | ---: | ---: | ---: | ---: | ---: |
| 1440 | 1.889 ms | 518 ms | 280–355 ms | 285 ms | 629 ms |
| 768 | 2.998 ms | 1.411 ms | 639–757 ms | 1.102 ms | 1.665 ms |
| 390 | 2.110 ms | 739 ms | 458–579 ms | 463 ms | 1.197 ms |

Die App misst ausschließlich den HTTP-Transport mit einer Stoppuhr. Je Breite wurden 18 erfolgreiche Listenabrufe, eine Detailöffnung und eine Änderung gemessen. Der nach der Änderung erforderliche Listenabruf zählt separat. Die maximale Antwortgröße der App-Listen betrug 31.482 Byte in UTF-8. Die Messdateien enthalten nur Vorgangstyp, Millisekunden und Bytezahl.

| Breite | Listenabrufe | Detail | Änderung |
| --- | ---: | ---: | ---: |
| 1440 | 241–1.054 ms | 412 ms | 683 ms |
| 768 | 362–1.194 ms | 674 ms | 1.278 ms |
| 390 | 229–647 ms | 402 ms | 444 ms |

## Grenzen

T33-21 und T36-11 sind für diese Teilabläufe belegt. Es gibt im geprüften Support-Postfach keine Exportaktion. Abteilungs- und Teamfilter sind weiterhin nur im Web erreichbar. Die Auswahlliste der App verwendet die vom Server zusammengefassten bis zu 100 Vereinszeilen. Die Anzahl der Tickets wird davon unabhängig paginiert. Offen bleiben mehr als 100 Vereine, der eigene Workflow des Schutzpostfachs, echte Geräte, Produktionsdatenbank und Dauerlast. Der einzelne Entzug einer Vereinsberechtigung wurde im Widget simuliert, der vollständige Entzug erfolgte verbunden. Die Messungen liefen lokal neben anderen Tests. Keine Abfrage lief in ein Zeitlimit. Für vereinbarte Zielwerte, reine SQL-Laufzeiten oder die Bildrate beim Scrollen liegt aus diesem Test keine Aussage vor.
