# Freigabe und Arbeitsbereichwechsel · 15.12.2026

Windows, gemeinsamer Arbeitsbaum `chat-upload-hotfix`, Basis `c7b9165e1` mit Änderungen aus Runde 48 und Trainerfreigabe. Der historische Bericht aus Runde 48 und dessen Patch zeigen den damaligen Stand. Für die neuere Prüfung gilt die [Fachmatrix](airmius-web-pruefmatrix.csv).

## Abgeschlossene Abläufe

**T15-01 · Trainerstatus.** Entscheidung des Auftraggebers am 15.12.2026. Nur die Genehmigung durch eine andere Person mit `system.manage` vergibt über diesen Antrag die allgemeine Rolle `coach`. Vorher zeigt der Antrag den Prüfstatus. Ein erneutes Absenden aktualisiert den offenen Antrag. Nach der Entscheidung sieht die antragstellende Person den Status und die Prüfnotiz. Die Meldung bei Ablehnung behauptet keinen pauschalen Rechteentzug. Bereits unabhängig bestehende Vereins-, Team- oder globale Rechte bleiben wirksam.

Die Webprüfung umfasste Abbrechen ohne Speicherung, Antrag, erneute Anmeldung, Freigabe und Ablehnung sowie Web- und API-Aufruf des Cockpits. Die PHP-Prüfung deckt auch Selbstfreigabe, fehlende Berechtigung, erneute Entscheidung, einen vorherigen Trainerzugang und einen Altantrag mit vorläufiger Rolle ab. Die Erstprüfung verwendete ein Finanzkonto. Dieses hat laut `app/Support/ClubPermissions.php` bereits `TRAINER_COCKPIT_VIEW`. Die Korrektur im Test verwendet einen Sportler ohne Zusatzrecht und prüft das Verbot bereits vor dem Antrag.

**Altdaten vor einer Einführung.** Offene Anträge mit `type=trainer`, `status=pending` und `role_activated=true` stammen aus der vorherigen Vergabepraxis. Vor einer Anpassung pro Konto die unabhängigen Rechte und bestätigten Anträge abgleichen. Es wurde keine produktive Datenbank gelesen oder geändert. Die neue Regel allein entzieht keine früher vergebenen Rechte.

**T34-05 · Arbeitsbereichcache.** Wechsel von Verein A zu B und zu einem anderen Konto. Private Rechnungen und Dateien, globale Suche, Vor- und Zurücknavigation ohne Verbindung, blockierter Browserspeicher, ein alter Tab, fehlende Sitzungsbestätigung, verspätete Antworten und erneute Suche wurden geprüft. Im alten Kontext verwendete Direktlinks liefern dem fremden Konto 403. Flutter prüft Suchergebnisse, Rechteentzug, Sitzungsende, private Bilddaten und Offline-Warteschlange. Die Bewertung gilt für den beschriebenen Wechsel. Ein vollständig getrenntes Gerät ohne Wechselsignal kann einen späteren serverseitigen Entzug erst beim nächsten Kontakt erkennen. Geräteübergreifende Push-Zustellung bleibt separat offen.

## Weitere Nachweise

- T35-01 und T35-02. 2.000 Unicode-Zeichen einschließlich Emoji und arabischer Schrift gespeichert, 2.001 abgewiesen. Leere, nur aus Leerzeichen bestehende und überlange Ablehnungsgründe abgewiesen. Eingabefehler für Zertifikate werden im Formular angezeigt.
- T35-04 und T35-12. Trainerantrag nach Abbruch leer geöffnet, zusätzlich Challenge-Entwurf, Vereinsprofil und Wiederholung nach verlorener Antwort. Edge mit 320 × 640, 768 × 1.024 und 1.440 × 900. Das ersetzt keine Bildschirmtastatur auf echter Hardware.
- T34-10. Private Vorschau und Download, öffentlicher Freigabelink mit Widerruf, eingeschränkter Zugriff auf geschützte Bilder, Fehlertexte und fremde Konten geprüft. Weitere Integrationen und Exporte bleiben offen.
- T36-11. 1.001 synthetische Teams mit mehrsprachigen Namen, 21 Seiten, je sechs SQL-Abfragen, vollständige Reihenfolge und Fremdverein 403. Lokale Einzelmessung 9,8 bis 20,9 ms, maximal 7.607 Byte für eine Seite. Keine Aussage über Produktionslast.
- T36-02. Sechs Inventartests bestanden. 1.058 Dateien, davon 348 ohne statisch belegten Einstieg. Die gezählten Testimporte belegen keine vollständige Bedienung.
- T33-21. Verwaltungslisten und Exporte zusätzlich in Flutter geprüft. Die [Vergleichsliste](admin-lists-r45.md) bleibt für verbleibende Unteraktionen maßgeblich.
- T01-14, T06-05/10/11 und T35-15. Lokale Simulationen, Zustandswechsel und Fehlerpfade bestanden. Kein echter OAuth-Dialog, kein Versand über FCM oder APNs, keine physische Kamera-, Datei- oder Standortprüfung und kein iOS-Build in diesem Lauf.

## Reproduktion

Nur im isolierten Checkout ohne Umgebungsdateien oder Konfigurationscache. Synthetische Daten, SQLite im Speicher beziehungsweise getrennte Browser-SQLite unter `tmp/browser-qa`. Die folgenden Teilprüfungen überschneiden sich mit dem Gesamtlauf.

- PHP 8.4.27 mit Projektkonfiguration, `APP_ENV=testing`, zufälligem App-Schlüssel und SQLite im Speicher. `php vendor/bin/phpunit --do-not-cache-result --filter 'RoleApplicationTest|TrainerReviewDeliveryTest|test_large_team_selector' tests/Feature` mit `QA_TEAM_METRICS=1` ergab 16 Tests und 2.287 Zusicherungen. Zuvor 90 Prüfungen mit 1.765 Zusicherungen. Beim neuen Web-Login musste im Test der zwischengespeicherte Guard nach Logout zurückgesetzt werden.
- `node --test tests/Frontend/uiInventory.test.mjs`, 6/6. `node node_modules/vite/bin/vite.js build --mode browser-qa --no-emptyOutDir` erfolgreich.
- `node node_modules/@playwright/test/cli.js test -c tests/Fixtures/trainer-approval.config.cjs --grep 'T15-01|T34-05|T34-10|T35-01|T35-12' --reporter=list`. Im ersten vollständigen Lauf 24 von 27 erfolgreich, drei falsche Erwartungen zum Finanzkonto. Danach gezielt mit `trainer-authorization-live private-history-live club-isolation-live` und `--grep 'T15-01|T34-05'` nachgeprüft. Alle zwölf Nachprüfungen bestanden, darunter die drei wiederholten Trainerfälle.
- Flutter im Verzeichnis `mobile/airmius_mobile` mit `flutter test --no-pub`. Die erste Auswahl scheiterte während paralleler Änderungen am Admin-Dialog, nach Korrektur 83/83 und 88/88 in zwei Auswahlen. Der optionale verbundene Lauf über `QA_CONTEXT_R45` war nicht aktiviert.
- `php scripts/qa-local.php` mit `FLUTTER_ROOT` und Projekt-PHP 8.4.27 im gemeinsamen Arbeitsbaum. 346,1 Sekunden. 4.570 reguläre Laravel-Tests bestanden, vier zunächst übersprungene Fälle im separaten Prozess bestanden. 294 Webtests, 1.480 Flutter-Tests, Flutter-Analyse und Web-Build erfolgreich. Protokolle `tmp/local-qa-f3b0c4ca7271` und `tmp/phpunit-d5ebf3853376`. PHP-Startwarnungen zu den veralteten Einstellungen `session.sid_length` und `session.sid_bits_per_character`.

## Noch benötigte Voraussetzungen

1. Einen tatsächlich angebotenen OAuth-Testanbieter mit für die Testumgebung hinterlegtem Rücksprung und einem Testkonto. Google oder Microsoft genügt für den beschriebenen Fachfall. Die Anmeldung und Zustimmung erfolgen direkt beim Anbieter.
2. Physisches Android-Gerät und iPhone mit Testversion und synthetischen Konten, funktionsfähige Push-Testkonfiguration für FCM und APNs, signierter iOS-Build oder dafür geeignete Testumgebung.
3. Isoliertes, repräsentatives Lasttestziel mit freigegebenem Testfenster, gewünschter Parallelität und Grenzwerten für Antwortzeiten und Antwortgrößen. Keine Lasttests gegen Produktion.

Für die restlichen Formular-, Vergleichs- und Rollenprüfungen ist keine zusätzliche fachliche Freigabe erforderlich. Keine Zugangsdaten oder Schlüssel im Chat übermitteln.
