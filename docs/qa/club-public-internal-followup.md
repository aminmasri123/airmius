# T34-04 · Öffentliches und internes Vereinsprofil

15.12.2026 · Runde 30 · Lokaler Arbeitsstand, Windows, ausschließlich synthetische Vereine und Konten.

## Befund und Korrektur

Die bisherige Notiz in der Web-Prüfmatrix belegte nur den fehlenden Mitgliederzugang für ein Sportlerkonto. Beim Nachlauf mit einem aktiven Mitglied zeigte das Verzeichnis unter `/vereine` erneut „Mitgliedschaft anfragen“. Dieselbe Person wurde auf der öffentlichen Detailseite mit „Jetzt mitmachen“ zur Registrierung geschickt.

Das Verzeichnis bietet bei schon verbundenen Konten den Einstieg „Profil“. Die öffentliche Detailseite verlinkt auf das konkrete Profil unter `/clubs/{id}`, wenn die bestehende `ClubPolicy::view` es erlaubt. Ein reguläres Sportlerkonto darf einen gelisteten, bestätigten Verein auch ohne Mitgliedschaft als eingeschränktes Profil sehen. Eine auf eigene Vereine beschränkte fremde Vereinsleitung erhält für diesen Verein keinen solchen Einstieg. Das entspricht `Club::scopeVisibleTo` und `ClubWorkspaceAccess`. Mitgliedschaft und Verwaltungsrechte ändern sich dadurch nicht.

Die öffentliche Vereinsdarstellung und das Gastangebot bleiben erhalten. Die Profilauswahl wird je Anfrage bestimmt. Der mobile Gastkatalog und die öffentlichen Vereinsfelder des Dienstes `PublicDiscoveryService` blieben unverändert.

## Verbundener Browserweg

Die bestehende Fixture `seed-isolation` erstellt zwei Vereine mit jeweils eigener Leitung und eigenen Mitgliedern. Die Leitung von Verein A lädt in der Vereinsablage eine synthetische Textdatei hoch. Die folgenden Konten verwenden getrennte Sitzungen.

| Rolle | Tatsächlich geprüft |
| --- | --- |
| Leitung A | Im Katalog entfällt die erneute Anfrage. Über den Vereinsnamen zur öffentlichen Darstellung und über den Profileinstieg zum richtigen Verein. Newsletter-Verwaltung sichtbar. In der Mitgliederverwaltung zwischen Anfragen und Mitgliedern wechseln. Die Liste enthält das Mitglied von A, nicht die Person von B. |
| Mitglied A | Derselbe öffentliche Weg, anschließend eigene Mitgliedskarte auf Knopfdruck, keine Newsletter-Verwaltung. Die Mitgliederverwaltung liefert HTTP 403. Die Datei wird über die Downloadaktion der Ablage heruntergeladen und ihr Inhalt geprüft. |
| Sportler B | Verzeichnis mit Beitrittsoption. Das eingeschränkte Profil von A zeigt eine Mitgliedschaftsanfrage, keine Mitgliedskarte, keine Newsletter-Verwaltung und keinen Namen des Mitglieds von A. Verwaltung und Download liefern HTTP 403. |
| Leitung B | Die öffentliche Detailseite von A zeigt das gelistete Team. Es gibt keinen Link zum internen Profil von A und keine Aufforderung zur erneuten Registrierung. |
| Gast | Nach den angemeldeten Konten dieselbe öffentliche Adresse in einer eigenen Sitzung öffnen. Gelistetes Team und Einstieg zur Registrierung sichtbar, keine Mitgliedsnamen oder interner Profillink. Profil, Mitgliederverwaltung und Dateidownload führen per HTTP 302 zur Anmeldung. |

Verzeichnis, Verwaltung und Ablage wurden über reguläre URLs geöffnet. Die Navigation vom Katalog zum Detail und weiter ins Profil, die Tabwechsel, das Anzeigen der Karte und die Dateiaktionen erfolgten über die Oberfläche. Die Gegenproben auf Verwaltung und Download nutzten dieselben Anwendungsadressen mit den jeweiligen Sitzungen.

## Nachweise und Grenzen

**Alle 3 Browserläufe bestanden** bei 1440 × 900, 768 × 1024 und 390 × 844. Jeder Lauf umfasst alle fünf Rollen und Gastzustände.

- Edge auf `127.0.0.1:44913` mit isolierter SQLite-Datei, lokalem Vite-Teilbuild, Deutsch und blockierten externen Browseranfragen. `node tmp/qa15-nutrition/pub30build.mjs` und `node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/pub30.config.cjs club-isolation-live.spec.mjs -g T34-04 --max-failures=1`. Build- und Konfigurationsdateien sind lokale Hilfen des Spiegels. Im eingerichteten Standardprüfstand ist der Fall in `tests/Browser/club-isolation-live.spec.mjs` über `-g T34-04` auswählbar.
- PHP 8.4.27 mit eigenem Testschlüssel, `APP_ENV=testing`, SQLite im Arbeitsspeicher, leerer DB-URL sowie Mail und Cache im Speicher. `php vendor/bin/phpunit --do-not-cache-result --no-coverage tests/Feature/PublicClubProfileNavigationTest.php tests/Feature/ClubDiscoveryVisibilityTest.php tests/Feature/PublicDiscoverySeoTest.php tests/Feature/ClubPolicyDocumentTest.php` ergab **20/20 Tests und 768 Assertions**. PHP meldete zwei veraltete session.sid-Einstellungen. JavaScript- und PHP-Syntaxprüfungen waren fehlerfrei.
- Der neue PHP-Test vergleicht die öffentliche Vereinsstruktur für Gäste vor und nach Anmeldung, Mitglied, Leitung, fremde Leitung und Außenstehende im selben Prozess. Keine interne Mitgliedsnummer, Steuernummer oder private Kontaktadresse gelangt in die öffentliche Antwort. Die Inertia-Antworten für angemeldete Konten tragen `no-store`. Bestehende Tests prüfen zusätzlich öffentliche und interne Vereinsdokumente bei aktiver und ehemaliger Mitgliedschaft.

Der Lauf betrifft den Vereinseintrag und die genannten internen Ziele. Weitere öffentliche Objekte, Sonderrollen, native Apps, weitere Sprachen und Browser-Engines waren nicht Teil dieses Nachlaufs. Keine reale Kommunikation, kein externer Dienst und keine produktiven Daten.
