# Vereinsauswahl im Support · Runde 41

Stand 15.12.2026 im lokalen Arbeitsbaum `chat-upload-hotfix`. Fortschreibung der [Runde 40](support-lists-r40.md) für T33-21, T36-11, T35-04 und T35-12.

## Bestätigter Ausgangsbefund

`SupportTicketController::tenantSlaReport` lieferte höchstens 100 Vereinszeilen. Flutter erzeugte die Vereinsauswahl nur daraus. Bei übergreifendem Supportrecht lieferte auch das Web keine zusätzliche Liste verknüpfter Vereine. Die betroffenen Tickets waren grundsätzlich abrufbar, die Vereinsauswahl zum Filtern blieb unvollständig. Der neue Laravel-Test mit 103 sichtbaren Vereinen scheiterte zunächst an den fehlenden Seiteninformationen.

## T33-21 · Auswahl, Rückkehr und Rechte

* `GET /api/v1/admin/support/tickets` versteht zusätzlich `tenant_page` und `tenant_per_page`. Die neuen Oberflächen fordern 25 Vereinszeilen an. Ohne diese Parameter bleibt der bisherige Umfang von bis zu 100 Zeilen in `data.tenants` erhalten. `data.tenant_pagination` meldet die Gesamtzahl und die aktuelle Seite. Alte Clients erhalten die bisherige erste Seite und müssen für die neue Navigation aktualisiert werden.
* Aus der sichtbaren Grundmenge des jeweiligen Postfachs werden Vereine nach überfälligen Fällen, offenen Fällen und als stabilem letzten Sortierkriterium nach ID gruppiert. Nur die Namen der aktuellen Vereinsseite und gegebenenfalls eines ausgewählten Vereins werden per ID gelesen. `data.selected_tenant` enthält dessen ID und Namen nur bei mindestens einem sichtbaren Ticket in diesem Postfach. Der Bericht erfordert keine vollständigen Vereins-, Mitglieds- oder Teammodelle. Die bestehende Detailauswahl für verknüpfte Webvereine bleibt auf die jeweils berechtigten Bereiche begrenzt.
* Web und Flutter haben getrennte Seiten für Tickets und Vereinsbericht. Die Auswahl des letzten Vereins mit 26 Tickets, der Wechsel zu Ticketseite 2 sowie das Zurückblättern im Vereinsbericht lassen den ausgewählten Verein und den ältesten Treffer sichtbar. Ein geschützter Verein ohne allgemein sichtbare Fälle erscheint weder in der Übersicht noch als Auswahl.
* Pro Breite meldet sich ein neues synthetisches Konto mit allgemeiner Supportberechtigung und zusätzlichem Leserecht für genau einen Verein an. Edge und der Flutter-Client nutzen getrennte Anmeldungen am selben Server. Nach Entzug des allgemeinen Rechts verweigert Laravel beiden Sitzungen den alten Vereinsfilter mit HTTP 403. Nach Zurücksetzen erscheint ausschließlich der verbleibende Leseverein. Die Rollenregeln der Anwendung blieben unverändert.

## T35-04 und T35-12 · Schmale Geräte und Abbruch

In Flutter lief der Bearbeitungsdialog beim Drehen auf 640 × 320 um 118 Pixel nach unten über. Nach der ersten Korrektur blieben während der Tastaturanimation 6 Pixel Überlauf. Der isolierte Widget-Test reproduzierte außerdem beim Schließen die Verwendung eines bereits freigegebenen `TextEditingController`. Jetzt scrollen Titel und Felder gemeinsam, die Aktionsleiste behält Platz und das Formularfeld verwaltet die Lebensdauer der Notizeingabe.

* Edge öffnet das Ticket und den Nachrichtenverlauf nach dem Wechsel der beiden Listen. Die noch ungespeicherte Notiz bleibt beim Schließen des Verlaufs im Formular sichtbar. Der Test leert sie ausdrücklich und prüft, dass keine Änderung gesendet wurde. Die mobile Variante verwendet 320 × 640 und 640 × 320 und prüft die Dokumentbreite in beiden Ausrichtungen.
* Das Flutter-Widget kehrt aus dem Verlauf über das Navigationssignal `popRoute` zurück. Es prüft die unveränderten Abfrageparameter und die zweite Ticketseite. Beim Bearbeiten wird eine Notiz eingegeben, die Ansicht gedreht, „Abbrechen“ gewählt und das Formular erneut geöffnet. Das gespeicherte Notizfeld ist leer. Ein weiteres Zurück schließt den erneut geöffneten Dialog ohne Änderung. Der schmale Lauf nutzt 320 × 640, eine simulierte Tastaturkante von 230 Pixeln und 640 × 320.
* Für die bestehenden 110 synthetischen Testtickets aus Runde 40 bleiben die erlaubte Statusänderung, die verweigerte Änderung im Leseverein und der vollständige Entzug beider Vereinsberechtigungen im separaten Test erhalten.

## T36-11 · Verbundene Messung

Der gemeinsame Durchlauf bestand zunächst in fünf von sechs Fällen. Bei der Smartphone-Prüfung suchte die Testbrücke den 17. Eintrag des Flutter-Auswahlmenüs, bevor dieser durch Scrollen aufgebaut wurde. Nach Ergänzung des Scrollens bestand die gezielte Wiederholung mit `--grep Vereinsseiten --project smartphone` mit **1/1**. Damit sind die beiden Abläufe jeweils auf drei Breiten belegt. Der Wiederholung ging ausschließlich eine Änderung an der Testbrücke voraus.

Die Tabelle zeigt die erfolgreichen Durchläufe der neuen Vereinsprüfung mit je sechs Vereinsseiten. In Edge wurden zehn erfolgreiche Listenaktionen pro Breite bis zur überprüften Anzeige gemessen. In Flutter erfasst die Stoppuhr je elf erfolgreiche HTTP-Listenabrufe pro Breite. Die größte Antwort bezieht sich auf das unkomprimierte JSON der vollständigen Listenanfrage mit höchstens 25 Ticketzeilen und 25 Vereinsaggregaten. Lange Netzwerkwege und Datenbankparallelität sind dabei nicht simuliert.

| Breite | Sichtbare Vereine | Web Einstieg | Web je Folgeseite | Web Vereinsfilter | Flutter Liste | Größte Antwort |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 1440 | 136 | 1.330 ms | 226–463 ms | 244 ms | 202–981 ms | 33.988 Byte |
| 768 | 139 | 1.318 ms | 229–501 ms | 243 ms | 208–315 ms | 33.969 Byte |
| 320 | 142 | 1.843 ms | 245–519 ms | 320 ms | 196–360 ms | 33.925 Byte |

## Lokale Reproduktion und Nachweise

Windows, PHP 8.4.27, SQLite, lokal installiertes Edge und Flutter-SDK. Für die isolierte Wiederholung sind die Abhängigkeiten installiert und `FLUTTER_ROOT` sowie PHP im lokalen Pfad eingerichtet. Wie in Runde 40 diente der QA-Ordner `tmp/browser-qa-support-lists` als eigener Spiegel. Nur die beiden neuen Support-Modi wurden zusätzlich freigeschaltet. Die Zugangsdaten erzeugt das Setup. Die Tests verifizieren die feste Loopback-Adresse, Suite und SQLite-Kennung vor dem Login. Es gab keine externe Zustellung, keine Produktivkonten und keine echten Nachrichten.

```powershell
$env:TEST_TOKEN = 'r41support'
node scripts/browser-qa.mjs --support-lists setup
node --max-old-space-size=6144 node_modules/vite/bin/vite.js build --mode browser-qa --outDir tmp/browser-qa-support-lists/public/browser-qa-build
$env:AIRMIUS_QA_SUPPORT_LISTS = '1'
node node_modules/@playwright/test/cli.js test -c playwright.admin-lists.config.mjs --max-failures=1
```

Der integrierte Runner nutzt Port 45185. Bei separater Flutter-Kopie wie in diesem Lauf verweist `AIRMIUS_QA_SUPPORT_MIRROR=1` auf `tmp/browser-qa-support-lists/mobile`. Die neue Fixture `seed-support-clubs` legt einmalig 103 Testvereine mit allgemein sichtbaren Vorgängen sowie einen ausschließlich vertraulichen Fall in einem weiteren Verein an. Weitere synthetische Ticketbestände im isolierten Ordner bleiben bestehen. Die Gesamtzahl ist daher je nach Wiederholung unterschiedlich. Der Test prüft die vollständige Menge einschließlich aller 103 vorbereiteten Vereins-IDs und simuliert den Teilentzug mit `seed-revoke-support-clubs`.

* Die in [Runde 40](support-lists-r40.md) genannte PHPUnit-Auswahl mit `--do-not-cache-result`, `APP_ENV=testing`, SQLite `:memory:` und eigenem Token bestand mit **43 Tests und 1.107 Assertions**. Dazu gehört `SupportInboxFilterTest::test_inbox_club_pages_preserve_the_filtered_ticket_page_and_drop_revoked_names`. Abgedeckt sind Standardumfang älterer Clients, fünf lückenlose Seiten mit 103 sichtbaren Vereinen, die Rückkehr von einer nicht belegten Seite, vertrauliche und konfliktbehaftete Fälle, ein ungültiger Seitenbereich und verweigerte Zugriffe.
* Flutter mit `flutter test --no-pub --concurrency=1 test/admin_support_pagination_test.dart test/support_ticket_lifecycle_test.dart test/support_inbox_notification_test.dart test/admin_reload_test.dart`. **17/17 bestanden**. Der Test mit simuliertem Transport verifiziert zusätzlich, dass eine neue Notiz nach dem Abbruch erst durch ausdrückliches Speichern genau einmal und mit erhaltenen Sonderzeichen übermittelt wird. `dart analyze` meldete in Postfach, API-Client, Widget-Test und Brückentest keine Probleme.
* Offen bleiben eine Auswertung bei dauerhafter Last, Produktionsdatenbanken, physische Tastaturen und reale Mobilgeräte, der Wechsel zu einem anderen Benutzer und die unabhängigen Schutzabläufe. Dieser Test umfasst Vereine mit sichtbaren Tickets. Er prüft keine globale Verzeichnisliste für Vereine ohne Vorgänge. Ein Vergleich mit vereinbarten Produktionsgrenzwerten war nicht Teil des lokalen Laufs.
