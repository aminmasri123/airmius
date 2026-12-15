# Modul 04 · Challenges und Motivation

## 15.12.2026 · Runde 33 · Nachprüfung

[Abbruch und Zurück](draft-navigation-followup.md) schützen beim Schließen und beim Wechsel des Challenge-Entwurfs vor unbeabsichtigtem Verlust.

## 15.12.2026 · Runde 32 · Challenge-Texte

Die [Eingabeprüfung](unicode-input-followup.md) deckt Neuanlage, Änderung und Abruf ab. Titel, Beschreibung und Einheit zählen auch ein Emoji am Ende wie die API. Überlange Eingaben bleiben bis zur Korrektur stehen.

## 14.12.2026 · Runde 11 · Fehlende Bestätigungen und Vereinsrechte

Das Web bringt den Hinweis und die Schaltfläche für den erneuten Versuch über die feste mobile Navigation. Im Formular bleiben Kommentar und Neuanlage bei fehlender Bestätigung erhalten. Das Web sperrt die unbestätigte Challenge-Eingabe bis zur Wiederholung oder zum Abbruch. Die App hat eindeutige Aktionen für Entwurf und Veröffentlichung, lokalisierte Einheiten und eine Auswahl für lange Sportnamen. Bei 320 Pixeln und 130 % Schrift sind alle vier Sprachen geprüft. Bei 360 × 800 wurden die Bestätigungen für Kommentar und Entwurf nach dem echten lokalen Speichern verworfen und die Anfragen wiederholt. Beide Ergebnisse waren im Web einmal vorhanden. [Nachweise](../TEST_RESULTS.md)

## 14.12.2026 · Runde 10 · Challenges und Auszeichnungen

Alle sechs T13-Fälle sind lokal bestanden. Öffentliche und private Teilnahme, Datumskorrektur, Kommentar, Abschluss und Absage wurden im Browser mit getrennten Konten geprüft. Der Flutter-Client arbeitete gegen dasselbe lokale Backend. Der App-Test zeigt den Vergabegrund nach einer privaten Trainingseinheit. XP-Schnappschüsse werden pro Auszeichnung angezeigt. Ein erneuter Abruf nach einem Ladefehler erhält die bereits geladene Liste. Die Frist im Test wurde durch Ändern des Enddatums eines synthetischen Datensatzes erreicht. Physische Geräte und konkurrierende Datenbankzugriffe bleiben offen. [Testergebnisse](../TEST_RESULTS.md)

**Gemeinsame Nachprüfung am 14.12.2026, Runde 4.** T13-01 bis T13-05, Teilabläufe. Die Zugehörigkeit zu Öffentlich, Meine, Einladungen oder Verein und Team wird vor der Seiteneinteilung ermittelt. Ein Test mit 101 öffentlichen Challenges und weiteren privaten Einträgen prüft, dass Einladungen und Entwürfe auffindbar bleiben. Web und Flutter-Client wechselten zwischen Einladung, Annahme, wiederholtem Check-in, Kommentaren und Absage. Sechs Browserprüfungen deckten verspätete Antworten und erneutes Absenden ab. [Testergebnisse](../TEST_RESULTS.md).

14.12.2026 · Windows · Basis c7b9165e1 mit lokalem Diff. Nur synthetische Daten.

## Befunde und Verhalten

- T13-01/02 und T34. Einstieg über auth.challenges.index (routes/auth.php), Flutter ChallengesScreen und /api/v1/challenges. Bisher genügte laut Challenge::scopeVisibleTo ein alter Teilnahme-Datensatz auch nach dem Austritt. Für Vereins-Challenges gilt jetzt die aktive direkte Mitgliedschaft, für Teams die aktuelle Zuordnung. Der Ersteller behält Zugriff. Private Einladungen bleiben eigenständig. Kommentarhinweise berücksichtigen die aktuelle Gruppe.
- T13-02 und T46. Join und Einladung verwenden dieselbe Transaktion mit Sperre der Challenge. Eine identische Antwort lässt Zeitstempel und Erstellerhinweis unverändert. SQLite prüft sequenzielle Wiederholungen, keine parallelen Sperren auf MySQL.
- T13-03/05. Widerspruch am 14.12.2026 im API-Controller zwischen challengeData (can_checkin nur aktiv) und checkin (historisches Datum nach Ende zulässig). Jetzt sperrt auch der Server nach Ablauf. Korrekturen innerhalb der Laufzeit bleiben möglich. Vor Start ist Teilnahme erlaubt. Nach Absage oder Ablauf entfallen Antwort und Austritt in Vue und Flutter.
- T13-04. Teilnehmerkommentar und Zugriff nach Austritt geprüft. Öffentliche Kommentare bleiben für den sichtbaren Kreis lesbar. Keine Änderung der Aufbewahrung oder der historischen Teilnahme.
- T13-06. Routen und Ranglisten laufen über AthleteMotivationService. Die XP-Tests prüfen die Wiederholung desselben Quellereignisses, Badges, Grenzen und Level. Keine neue XP-Regel für manuelle Challenge-Check-ins eingeführt.

## Lokale Prüfungen

- PHP 8.4.27 mit phpunit.xml, SQLite :memory:, Mail array, Broadcast null. vendor/bin/phpunit tests/Feature/ChallengeFeatureTest.php tests/Feature/GamificationServiceTest.php tests/Feature/TrainingGamificationIntegrationTest.php tests/Feature/AthleteMotivationApiTest.php
- Flutter in tmp/module04app mit Offline-Cache und flutter test --no-pub --concurrency=1 test/challenges_test.dart test/challenge_feedback_test.dart test/challenge_people_picker_test.dart test/challenge_input_test.dart. 13 bestanden. Rollen, API-Vertrag, Fehlerhinweise, Suche mit 100 Personen und Zahlenvalidierung (T35). Wegen fehlender Cache-Versionen process 5.0.5 und webdriver 3.1.0 in der Testkopie. Windows blockierte Plugin-Symlinks bei pub get, die Widget-Tests liefen mit vorhandener Paketkonfiguration.
- Chromium mit Playwright, lokal kompilierte Index.vue ohne App-Layout oder Tailwind, Inertia, Übersetzungen und Axios simuliert. Vier öffentliche Karten mit ausstehender Teilnahme laden. Annehmen und Ablehnen nur bei active und upcoming, ausgeblendet bei cancelled und finished. Fokus auf Annehmen, Tab erreicht Ablehnen. Bestanden bei 1440, 768 und 360 px, 24 px Basisschrift, 360 px RTL. Keine visuelle Layoutabnahme.

## Offen

Vollständiger Browser-Login, native Geräte mit gelockten Paketen, Ende-zu-Ende-Wechsel zwischen Motivation, Badges und Challenges, echte Offline-Wiederaufnahme, parallele Requests, visuelle Auswahl und Überlauf mit großer Schrift, Lade- und Leerzustände, Sponsor- und Familienkontexte sowie vollständige T34/T35/T46-Matrix bleiben offen. Keine Freigabe der gesamten Matrix. Kein passender offener MVP-Eintrag gefunden.

PHPUnit im finalen Lauf mit allen vier Dateien **22 Tests, 279 Assertions bestanden**. git diff --check ohne Befund.

## Zweite Runde · 14.12.2026 · T13-03, T13-06, T35 und T46

Windows, Worktree 21ff, c7b9165e1 mit beiden lokalen Änderungsrunden. Nur Clientänderungen in dieser Runde. Die Sichtbarkeits-, Zeit- und Vergaberegeln der ersten Runde gelten weiter.

### Reproduzierte Befunde und Korrekturen

- Web. Nach einem fehlgeschlagenen PUT zeigte das Zahlenfeld im Chromium-Test einen leeren Wert statt 10. Die Eingabe bleibt jetzt im Arbeitsspeicher je Challenge, Zeitraum und Slot. Pro Challenge läuft nur eine Speicherung. Nach erfolgreichem PUT lädt die Seite nur die betroffene Challenge. Falls dieses GET scheitert, zeigt sie den bestätigten Speicherstand an und bietet „Fortschritt neu laden“ an. Der erneute Abruf schreibt nichts. Der Inertia-Verlauf merkt sich Filter und Datum je Nutzer, keine Zahlenentwürfe.
- Flutter. Die Validierung rief zuvor selbst bei leerer Eingabe den allgemeinen Aktualisierungspfad auf. Die Eingabeprüfung erfolgt jetzt vor dem Aufruf. Ein Doppeltipp bleibt bis zum nächsten Bildaufbau gesperrt. Ein sofort fehlschlagendes GET war im Test als unbehandelte 503 sichtbar. Der FutureBuilder übernimmt den Abruf jetzt direkt beim Aufbau. Der Fehlerbildschirm kann genau den Abruf wiederholen.
- Flutter. Aus dem Fortschritt führt ein direkter Link zu „Meine Badges“. Bei Rückkehr liest die Detailseite den Serverstand neu ein und behält unbearbeitete Serverwerte nicht im Eingabecontroller. Lokale, noch nicht gespeicherte Entwürfe bleiben erhalten. Bei 360 × 800 und Schriftfaktor 1,3 lief die bisherige Badge-Karte um 58 Pixel über. Die Karten behalten ihre Spaltenzahl und wachsen mit ihrem Inhalt.

### Nachweise

- Chromium, 3/3 bestanden. Neuer Test in tests/Browser/challenge-progress.spec.cjs. Lokaler Aufruf mit vorhandenem Playwright und temporärer Konfiguration ohne Webserver über node node_modules/@playwright/test/cli.js test --config tmp/module04.config.cjs challenge-progress.spec.cjs --reporter=list --max-failures=1 (Abhängigkeiten aus dem lokalen Referenzcheckout). Ein Worker, Breiten 1440, 768 und 360 px. Bei 360 px RTL und 24 px Basisschrift. Enter, fehlgeschlagener PUT, Doppelsubmit, GET-Fehler, reiner Leseversuch, 100 Prozent, Badge „Trainingsstart“, Browser-Zurück und korrigierter Wert 8 statt 10. Genau zwei PUTs einschließlich des ersten Fehlversuchs. Kompilierte Challenges/Index.vue und Badges/UserIndex.vue mit synthetischen Antworten, Hash-Navigation und simuliertem Inertia-Speicher. Keine Prüfung des vollständigen Tailwind-Layouts oder des echten Inertia-Verlaufs.
- Flutter, 14/14 bestanden. In derselben Offline-Kopie wie in Runde 1 mit aktualisierten Screens und neuem Test über flutter test --no-pub --concurrency=1 test/challenge_progress_test.dart test/challenges_test.dart test/challenge_feedback_test.dart test/challenge_input_test.dart test/challenge_people_picker_test.dart --reporter expanded. Der neue Test prüft leere Eingabe, zwei simulierte 503, Doppeltipp, vier Detailabrufe einschließlich Wiederholung und Rückkehr, zwei PUTs einschließlich Fehlversuch, Badge mit 25 XP, Detailgrund und geänderten Fortschritt. Vorhandenes synthetisches Trainingsbadge, keine XP-Vergabe durch den Check-in behauptet.
- Offen bleiben reale Geräte und gesperrte Paketversionen, eine verbundene Laravel-/Inertia-Sitzung, die Offline-Warteschlange und gleichzeitige Änderungen von zwei Geräten. Keine erneute Backend-Prüfung in dieser reinen Clientrunde. Keine externe Zustellung.
