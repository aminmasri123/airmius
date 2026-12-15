# T45-06 · Websiteprojekt vom privaten Entwurf bis zur Antwort

## Stand vom 15.12.2026

**T45-06 im Web bestanden.** Die abschließende Wiederholung nach der Backend-Ergänzung für ältere Clients bestand auf allen drei Breiten in 3,7 Minuten. Sie umfasst den Verlust einer Uploadbestätigung, die zwischenzeitliche Änderung in einer zweiten Sitzung und die Zustellung der Antwort im Web. Alle zwölf Screenshots wurden erzeugt, die Breitenprüfungen bestanden.

| Edge-Profil | Unterbrochene Bestätigung | Zusätzlich geänderter Entwurf | Abschlusslauf |
| --- | --- | --- | --- |
| Desktop 1440 × 900 | 40,8 Sekunden | 55,7 Sekunden | 1,1 Minuten |
| Tablet 768 × 1024 mit Touch | 1,1 Minuten | 46,9 Sekunden | 1,2 Minuten |
| Smartphone 390 × 844 mit Touch und Mobilansicht | 1,0 Minute | 52,2 Sekunden | 1,3 Minuten |

Der in [Modul 18](module-18.md) für Runde 28 festgehaltene Widerspruch betraf die damalige Regel, nach der erst eingereichte Projekte Dateien annehmen konnten. Der aktuelle Stand trennt private Entwurfsdateien von Nachrichten. Die reguläre Kommentarfunktion bleibt im Entwurf gesperrt.

Der verbundene Test in [plans-live.spec.mjs](../../tests/Browser/plans-live.spec.mjs) verwendet im erweiterten Lauf vier getrennte Edge-Sitzungen für drei Konten. Der erste Verein bearbeitet den Entwurf mit demselben Konto in zwei unabhängig angemeldeten Browserkontexten, eine fremde Vereinsverwaltung prüft die Grenzen und die Plattformverwaltung meldet sich mit zweitem Faktor und erneuter Passwortbestätigung an. Eine zweite Gruppe synthetischer Konten liefert die fremde Vereinsverwaltung, weil die ersten beiden Vereine desselben Testdatensatzes eine gemeinsame Leitung haben.

## Ausgeführter Ablauf

1. Über „Website anfragen“ im Bereich „Webseite“ Verein, Projekttitel und Ziele auswählen bzw. eintragen. Das Speichern als Entwurf ist erst nach der Einwilligung aktiv. Nach dem Speichern stimmen Projekt, Verein und Status mit der Verkäufer-API überein.
2. Im privaten Projekt gibt es eine Dateiauswahl und keine Nachrichteneingabe. Ein vorzeitiger Kommentar über die API liefert HTTP 409. Sechs ausgewählte PNGs blockieren Speichern und Einreichen. „Auswahl verwerfen“ leert das Feld. Die zulässigen Dateien „Laufgruppe.png“ und „Startseite.png“ werden mit verschiedenen Bildinhalten im Browser erzeugt und privat gespeichert.
3. Eine dritte Datei „Entfernen.png“ wird gespeichert. Playwright leitet den echten Upload an Laravel weiter und unterbricht einmalig die Antwort nach dem HTTP 200. Der Browser zeigt „Speichern nicht bestätigt“ und sperrt die Einreichung. „Auswahl verwerfen“ lädt die Serverdaten nach und zeigt alle drei vorhandenen Dateien. Ein fremder Vereinsverwalter darf weder das Projekt abrufen noch eine Datei entfernen. Signierte Links des Eigentümers liefern bei beiden anderen Konten HTTP 403. Nach Abbruch der Löschbestätigung bleiben drei Dateien. Nach der Bestätigung liefert der bisherige Link der entfernten Datei HTTP 404. Beim erneuten Öffnen des Projekts stimmen beide verbliebenen Downloads bytegenau mit den Originalen überein. Die Downloads tragen `Cache-Control: no-store`.
4. Vor der Einreichung bleibt die Suche im Administrationskatalog ohne dieses Projekt. Der direkte Webaufruf und die Projekt-API liefern für die Verwaltung HTTP 403. Weder der Web-Posteingang noch die Benachrichtigungs-API zeigen eine Meldung zu dieser Anfrage.
5. In einer zweiten Sitzung lädt der Verein „Neue-Version.png“ hoch, während die erste Seite weiterhin nur die zwei zuvor geprüften Dateien anzeigt. Die erste Seite sendet beim Einreichen nachweislich den bisherigen Wert von `draft_files_revision`. Laravel antwortet mit HTTP 409 und `draft_files_changed`. Die Seite lädt selbstständig alle drei Dateien und zeigt einen Hinweis zur erneuten Prüfung. Der Entwurf bleibt privat. Katalog und Benachrichtigungen der Verwaltung enthalten weiterhin keinen Treffer. Projekt und zusätzlicher Dateilink sind für sie gesperrt.
6. Die erste Sitzung prüft die drei Dateiinhalte, entfernt „Neue-Version.png“ und kontrolliert den bisherigen Link auf HTTP 404. Erst das erneute „Anfrage absenden“ mit dem geprüften Stand der zwei verbliebenen Dateien liefert HTTP 200 und setzt den Status auf `new`. Der nachträgliche Löschversuch des Vereins über die Entwurfsroute liefert HTTP 409. Im Administrationskatalog steht genau die passende Anfrage. Die Verwaltung öffnet die Benachrichtigung `club.website_project.updated` über ihren sichtbaren Link. Projekt, Dateinummern und beide Dateiinhalte stimmen. Der fremde Verein erhält weiterhin HTTP 403 über Web, API und den signierten Dateilink der Verwaltung.
7. Die Verwaltung schreibt eine individuelle Antwort. Der Verein öffnet die Benachrichtigung `club.website_project.comment` im Web. Im selben Projekt stehen die Antwort und genau die beiden ursprünglichen PNGs. Beide Benachrichtigungen wechseln durch das Öffnen auf gelesen. Für die fremde Vereinsverwaltung bleibt die Liste der Meldungen zu diesem Projekt leer.

## Umgebung und Wiederholung

Windows, PHP 8.4, Laravel mit isolierter SQLite, eigener privater Ablage, Mail-Fake und gesperrten externen HTTP-Aufrufen. Der Test begrenzt Browseranfragen auf den lokalen Ursprung und prüft vor der Anmeldung den Header `X-Airmius-Browser-QA: isolated-sqlite`. Der isolierte Spiegel unter `tmp/qa35website` verwendete Port 44916, einen separaten Vite-Build und einen Playwright-Worker. Für eine Wiederholung mit der regulären, vorbereiteten lokalen Testumgebung und installiertem Playwright-Browser lautet der gezielte Aufruf

```text
npm run build:browser-qa
npm run test:browser -- tests/Browser/plans-live.spec.mjs -g "T45-06"
```

Im erweiterten Lauf erzeugt Playwright je Bildschirmgröße die Ansichten `T45-06-Privater-Entwurf.png`, `T45-06-Geaenderte-Dateien.png`, `T45-06-Eingereicht.png` und `T45-06-Antwort.png`. An diesen vier Stellen darf das Dokument nicht breiter als der sichtbare Bereich sein.

Im separaten Spiegel lautete der eigentliche Aufruf für den Nachlauf

```text
node tmp/qa35website/plans-build.mjs
node node_modules/@playwright/test/cli.js test -c tmp/qa35website/plans.config.cjs tests/Browser/plans-live.spec.mjs -g "T45-06" --output tmp/qa35website/allD
```

Der Browserlauf prüft die Weboberfläche und die geschützten API-Antworten derselben Sitzung. Beide Browserfenster sind gleichzeitig geöffnet. Die zweite Sitzung speichert ihre Änderung vor dem Einreichungsversuch der ersten. Der Test belegt diesen veralteten Bearbeitungsstand, ohne zwei gleichzeitige Datenbanktransaktionen vorauszusetzen.

Der aktuelle Webclient übermittelt den Stand der Dateiliste bei beiden Einreichungsversuchen. Nach der vom Backend ergänzten Regel dürfen ältere Clients ohne `draft_files_revision` nur Entwürfe ohne Anhänge einreichen. Bei vorhandenen Anhängen wird HTTP 409 erwartet. Die separaten Gegenproben im [Laravel-Test](../../tests/Feature/WebsiteProjectCollaborationTest.php) heißen `test_private_files_follow_the_club_draft_through_submission_and_reply` und `test_two_open_draft_views_must_recheck_files_even_if_the_count_did_not_change`. Sie behandeln auch den Austausch einer Datei bei unveränderter Anzahl. Sie zählen nicht zu den Browserergebnissen.

Die mitgelieferten mobilen Sprungziele werden als Zeichenketten geprüft. Eine installierte App, physische Geräte, echte E-Mail- oder Push-Zustellung und andere Sprachvarianten sind mit diesem Lauf nicht abgenommen.
