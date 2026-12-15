# Globale Websuche und Kontowechsel · Runde 38

15.12.2026 · T34-05 · Lokaler Windows-Arbeitsstand. Der Nachweis betrifft die globale Suche im Kopfbereich und die zugehörigen Ziele in einem gemeinsamen Browserprofil. Die übrigen Arbeitsbereiche sind damit nicht vollständig geprüft.

## Fachliche Abgrenzung

Die [globale Suche](../../app/Services/GlobalSearchService.php) berücksichtigt die tatsächlichen Rechte des angemeldeten Kontos über Vereinsgrenzen hinweg. Insbesondere gelten für Rechnungen die Verknüpfung zum Verein und das Leserecht für Finanzen. Die Kopfzeile zeigt den aktuellen Arbeitsbereich. Sie stellt keinen zusätzlichen Filter für die globale Suche dar. Die gespeicherten Ansichten des Bereichs `global_search` sind persönliche, bewusst gespeicherte Filter. Ein automatischer lokaler Verlauf eingegebener Begriffe ist in den Web-Suchkomponenten nicht implementiert.

## Vorher und nachher

- **Entwurf und Filter.** Bei 320 px blieb nach Escape und dem Wechsel von Verein A zu B im Dialog das Feld mit dem ungespeicherten Namen sichtbar. Der Suchdialog wird jetzt bei jedem Öffnen neu erzeugt. Die Kopfzeile beendet die Suche bei geänderter URL, aktivem Verein oder Konto. Der ungespeicherte Name und der aktive Typfilter verschwinden. Der bewusst gespeicherte Rechnungsfilter lässt sich unter B weiterhin anwenden.
- **Ersetzte Sitzung.** Bei verzögertem Hintergrundabgleich konnte der alte Tab nach der Anmeldung als anderes Mitglied die Suche im neuen Konto speichern. Laravel antwortete vor dem Fix mit 201. In der isolierten PHP-Gegenprobe führte eine aus der alten Sitzung ausgelöste Beitrittsanfrage für zwei berechtigte Vereinsmitglieder ebenfalls zu einer Weiterleitung mit 302. Der Webclient sendet bei der Suche, beim Abruf und Anlegen der persönlichen Suchansichten und beim direkten Teambeitritt die erwartete Konto-ID in `X-Airmius-Search-Actor`. Bei Abweichung antwortet Laravel vor dem Lesen oder Schreiben mit 409 und `search_actor_changed`. Die Suche schließt sich und die Seite lädt das aktuelle Konto. Der optionale Header dient ausschließlich zur Ablehnung veralteter Anfragen. Es bleiben die bestehenden Kontorechte, Besitzprüfungen und Rollen maßgeblich. Der v1-Vertrag und bisherige Aufrufe ohne Header bleiben kompatibel.
- **Verspätete Antwort.** Die Tabs teilen sich über `BroadcastChannel` die aktive Konto-ID mit. Sie übertragen keine Suchbegriffe oder Treffer. Bei abweichendem Konto schließt sich der bisherige Suchdialog. Das Schließen beendet noch ausstehende Leseanfragen. Gespeicherte globale Ansichten erhalten im Web `private, no-store`. Ein neuer Suchdialog übernimmt keine Antwort aus einer früheren Instanz.

## Verbundener Ablauf

Die [Edge-Prüfung](../../tests/Browser/search-context-live.spec.mjs) erzeugt je Durchgang über `seed-search` neue synthetische Konten und Vereine. Die lokalen PHP-Antworten bleiben echt. Nur das Eintreffen ausgewählter Antworten wird im Test verzögert.

1. Als Leitung in A einen Rechnungsfilter speichern, einen zweiten Namen eingeben, mit Escape schließen und über die Seitenleiste zu B wechseln. Ohne alten Entwurf neu öffnen und außerhalb des vorherigen Rechnungsfilters eine eigene Datei finden.
2. Unter B den persönlichen Filter anwenden und die Rechnung von A mit der richtigen Vereins-ID und Belegnummer öffnen. Rechnungsfenster schließen, Suche öffnen und mit Browser-Zurück zum Feed zurückkehren. Die Suche ist geschlossen.
3. Die private Datei suchen und den Browser offline setzen. Beim Wiederöffnen fehlen Treffer, Suchtext und gespeicherte Ansichten. Der ungespeicherte Name steht weder in Local Storage noch in Session Storage. Nach erneuter Verbindung sind die persönlichen Ansichten wieder erreichbar.
4. Eine echte Dateiantwort nach dem HTTP-Empfang zurückhalten. In einem weiteren Tab nach Abmeldung das zweite Konto anmelden. Die alte Suche schließt sich. Eine verspätete Antwort öffnet sie nicht wieder. Beim erneuten Abruf mit der alten Kennung lehnt der Server die Liste ab.
5. In einem Tab ohne `BroadcastChannel` und mit verzögerter Hintergrundaktualisierung versucht die alte Leitung, den Namensentwurf zu speichern. Der Server meldet 409. Nach dem vollständigen Neuladen erscheinen ausschließlich die Ansichten des Mitglieds. Seine erneuten Suchen nach der Rechnung und der privaten Datei der Leitung bleiben leer. Über die eigene gespeicherte Suche kann es den Beitritt zum richtigen Team beantragen und das Team öffnen.

## Prüfstand

PHP 8.4.27 mit flüchtigem Anwendungsschlüssel, `APP_ENV=testing`, SQLite `:memory:`, leerer DB-URL, Mailer, Sitzung und Cache im Speicher. Für den verbundenen Aufbau liefen ein separater Vite-Teilbuild und ein geschützter Laravel-Spiegel mit eigener SQLite auf 127.0.0.1, Port 44913. Der Test verlangt den Header `X-Airmius-Browser-QA: isolated-sqlite`, lässt nur dieses lokale Ziel zu und schließt externe WebSockets aus. Die Hilfsdateien im temporären Verzeichnis gehören zum lokalen Spiegel. Die neue Spec unterstützt auch den regulären QA-Einstieg.

```powershell
$env:TEST_TOKEN='r38-search'
node tmp/qa15-nutrition/search38build.mjs
node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/responsive34.config.cjs search-context-live.spec.mjs --project=narrow --project=landscape --project=tablet --project=desktop --max-failures=1
node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/contexts38.config.cjs contexts38.spec.mjs --project=desktop
$env:AIRMIUS_QA_BROWSER='C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'
node --test tests/Browser/saved-views-component.cjs
php -d memory_limit=384M vendor/bin/phpunit --do-not-cache-result tests/Feature/GlobalSearchSessionTest.php tests/Feature/GlobalSearchTest.php tests/Feature/SavedViewTest.php tests/Feature/TeamMemberManagementTest.php tests/Feature/TeamEntryPreservesClubMembershipTest.php tests/Feature/AccessibilitySmokeTest.php tests/Feature/LocalizationIntegrityTest.php
```

- T34-05 bestand in Edge auf 320 × 640, 640 × 320, 768 × 1024 und 1440 × 900. Vier von vier Durchläufen mit jeweils drei Tabs, zwei Konten, echtem Vereinswechsel und verzögerter Antwort, insgesamt 2,1 Minuten.
- T03-10 und T03-07 bestanden auf dem Desktop, zwei von zwei in 36,4 Sekunden. Die lokalen Auszüge aus [airmius.spec.mjs](../../tests/Browser/airmius.spec.mjs) verwenden den isolierten Einstieg und die Anmeldung des Testspiegels. Sie prüfen Umbenennen, Wiederöffnen und Löschen sowie die acht Ziele Rechnung, Dateivorschau, Team, Verein, Profil, Veranstaltung, Kurs und Produkt.
- Die bestehende Komponentenprüfung bestand bei 360, 768 und 1366 px mit RTL und 150 Prozent Schrift. Sie prüft verspätete Antworten, Offlinefehler, Wiederholung, Speichern und Umbenennen.
- PHP bestanden, 53 Tests und 764 Assertions. Der erweiterte Lauf erreichte zunächst das Speicherlimit von 128 MiB im Sprachbericht. Die Wiederholung mit lokalem CLI-Limit von 384 MiB benötigte 132 MiB.

## Grenzen

Kein produktiver Zugriff, kein echter Versand, keine externen Dienste. Die Offlineprüfung betrifft die Suche. Das vollständige Entfernen aller sonstigen Inertia-Seiten aus der Browserhistorie bleibt offen. Ohne Tab-Kommunikation erkennt die Suche einen externen Wechsel beim nächsten geschützten Abruf oder Schreibversuch beziehungsweise beim regulären Sitzungsabgleich. Eine bereits geladene Ansicht in einem anderen, vollständig blockierten Tab lässt sich bis zu einem solchen Signal nicht synchron entfernen. Keine Aussage zu anderen Browsern, physischen Geräten oder der Flutter-Oberfläche.
