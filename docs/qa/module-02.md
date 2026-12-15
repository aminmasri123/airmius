# Modul 02 · Sport und Fitness

## 15.12.2026 · Runde 41 · Freier Lauf

[Standortzugriff im Emulator](location-device-r41.md) mit ungenauer Freigabe, Rechteentzug, Wiederöffnung und manueller Alternative geprüft. Weitere Geräte und iOS bleiben offen.

## 15.12.2026 · Runde 33 · Nachprüfung

Die [Trainingszuordnung](team-choices-followup.md) übernimmt berechtigte Teams einschließlich der späteren Seiten. Beim Minimieren der [Gym-Ansicht](draft-navigation-followup.md) bleiben Übungsname, Satzanzahl und geöffnete Zusammenfassung erhalten.

## 15.12.2026 · Runde 32 · Training mit Sonderzeichen

Der [Gym-Test](unicode-input-followup.md) prüft Titel und Notizen bis zur zulässigen Grenze. Das letzte Emoji bleibt vollständig erhalten. Die Fehlermeldung im Web verschwindet nach Korrektur der Eingabe.

## 15.12.2026 · Runde 27 · Trainingsberichte

Der [Vergleich der drei Sichtbarkeiten](training-privacy-handoff.md) umfasst die direkte Ansicht, Weblisten, Pläne und den gegenseitigen Austausch in Flutter und Web. Der Kreis der Lesenden und die Berechtigung, Rückmeldung zu geben, werden separat geprüft. Der [Android-Update-Test](device-android-handoff.md) bestätigt außerdem den Zugriff auf einen bestehenden Eintrag mit 37 Minuten und 5,1 km.

## 15.12.2026 · Runde 24 · Vorschau übernehmen und Empfänger wechseln

### T09-11 · Eine Vorschau auf zwei Oberflächen

Ein synthetischer Trainer mit Pro-Tarif prüfte die Grenze mit 27 Wochen und die Zurückweisung bei fehlenden Profildaten mit HTTP 422. Anschließend wurden 13 Wochen mit je fünf Laufeinheiten zu 40 Minuten und einer Vorschau mit 65 Einheiten geprüft. Die wiederhergestellte Vorschau bewahrte das Startdatum. Nach Wechsel auf neun Wochen konnte die frühere Vorschau nicht mehr unverändert übernommen werden. Die Schaltflächen berücksichtigen Platz und zulässige Dauer. Aktiver Schritt und Sportauswahl sind semantisch gekennzeichnet.

In einer unabhängigen App-Sitzung desselben Kontos wurde der Bestätigungsdialog nach Setzen des Häkchens abgebrochen. Erst die ausdrückliche Übernahme im Browser erzeugte einen gespeicherten Plan mit 65 Einheiten. Bei erneutem Aufruf erschien die übernommene Vorschau nicht wieder als offener Entwurf. Die App prüfte 65 eindeutige Einheiten, Plankarte und Detailansicht.

Zwei Clients können vor der Übernahme unterschiedliche gültige Nachweise für dieselbe Erzeugung erhalten. Der Speicherablauf prüft die Erzeugung nun unter Sperre. Nach erfolgreicher Übernahme erhält der andere Client beim erneuten Speichern HTTP 422. Fehlgeschlagene Übernahmen verbrauchen die Freigabe nicht. Ein bereits vorher gespeicherter Altplan ohne Verknüpfung zur Erzeugung lässt sich damit nicht rückwirkend erkennen.

**Wiederholung** · Die lokale Browser-Testinstanz mit `scripts/browser-qa.mjs` und dem Testdatensatz `seed-ai-training` verwenden. `FLUTTER_ROOT` auf das SDK setzen und `AIRMIUS_QA_FLUTTER_BRIDGE=1` aktivieren. Playwright führt `tests/Browser/ai-plan-live.spec.mjs` mit `mobile/airmius_mobile/test_qa/ai_plan_bridge_test.dart` aus. Drei von drei Breiten bestanden im lokalen Spiegel auf Port 43786. Laravel prüft die Übernahme in `TrainingAiSafetyProofTest`. Der lokale Auftrag lief synchron mit simulierter Anbieterantwort. Die Prüfung umfasst keine IONOS-Laufzeit und keinen produktiven Warteschlangenbetrieb.

### T15-09 und T15-12 · Einzelpläne und Entzug einer Trainerrolle

Ein Teammitglied außerhalb der Auswahl konnte einen alten Einzelplan aufgrund einer zusätzlichen Teamzuweisung lesen. Der neue Test erhielt vor dem Fix 200 statt 404. Jetzt ignoriert die Leseabfrage veraltete Teamzuweisungen bei individueller Auswahl schon vor dem ersten Bearbeiten. Beim regulären Ersetzen der Zuordnung werden auch diese alten Zeilen ersetzt. Web und API berücksichtigen die Einzelzuordnung. Eine Bereinigung aller gespeicherten Pläne ist dafür nicht nötig.

Die Auswahl gilt für den Plan. Die verknüpfte Einheit hat keine eigene Teilnehmerliste. Der Trainer änderte die Teilnehmer und verlegte dieselbe Einheit von 9 auf 10 Uhr. Das abgewählte Mitglied erhielt beim Lesen 404 und beim Protokollieren 403. Das neu gewählte Mitglied protokollierte 29 von 32 Minuten. Auf dem Tablet verdeckte die Seitenleiste zunächst das erste Teilnehmerfeld. Der Dialog liegt jetzt davor.

Beim Entzug der Trainerrolle durch die Vereinsleitung scheiterten im ersten Team auch die Aktionen des bereits geöffneten Editors. Die Änderung von 32 auf 48 Minuten blieb aus. Das zweite Team blieb bearbeitbar. Ein eigenständiger Trainingsexport wurde nicht gefunden, daher ist T15-12 weiter teilbelegt.

**Nachweis** · `tests/Browser/trainer-cockpit-live.spec.mjs` auf 1440, 768 und 390 Pixeln bestanden. 46 Laravel-Tests mit 740 Assertions im Teillauf, darunter `TrainingPlanRecipientChangeTest`.

## 14.12.2026 · Runde 16 · Sportprofil, Training und Fortschritt

Lokaler Arbeitsstand unter Windows. Vier verbundene Abläufe in `tests/Browser/training-day-live.spec.mjs`, jeweils in Edge mit 1440 × 900, 768 × 1024 und 390 × 844. Zwölf erfolgreiche Kombinationen in getrennten Läufen. Die isolierte Instanz lief unter `127.0.0.1:44916` mit eigener SQLite, lokalem Vite-Build, Array-Mailer und gesperrten externen Browseranfragen. Pro Test neues synthetisches Teammitglied, aktueller Trainer und fremdes Vereinskonto in getrennten Browserkontexten. Deutsch und UTC. Der Sportartenkatalog brauchte zusätzlich `SportSkillSeeder` für die Fähigkeiten.

| Fall | Nachweis in allen drei Breiten |
| --- | --- |
| T09-01 | Fußball mit Erfahrung „Erfahren“ und privater Voreinstellung hinzugefügt, eine Fähigkeit auf „Stark“ gesetzt und mit Notiz neu geladen. Trainer und fremdes Konto sehen in Profil und Fähigkeiten das öffentliche Tennis, kein privates Fußballprofil. Die private Notiz fehlt auch in beiden Seitenantworten. |
| T09-02 | Unter Einstellungen und Verknüpfungen verhindert die Eingabeprüfung eine negative Dauer. Ein Lauf vom Vortag um 09:30 mit 38 Minuten, 5,25 km und 310 kcal erscheint nach Neuladen und über die App-API mit 2280 Sekunden und 5250 Metern. Umbenennung behält ID und Dauer. Bestätigtes Löschen entfernt den Eintrag auch nach Neuladen und in der API. Der Editor unterstützt nur das Umbenennen. PHP prüft zusätzlich ungültiges Datum und Werte sowie verweigertes Umbenennen und Löschen durch ein fremdes Konto. |
| T09-03 | Der Trainer erstellt einen Wochenplan für QA Team A. Erst nach Freigabe sieht das Mitglied den lesbaren Plan und öffnet „Ballkontrolle + Sprints“ mit Dribbling-Parcours und acht Sprints über je 20 m. |
| T09-04 | Aus der Einheit ein Protokoll erfasst, gespeichert und erneut geöffnet. Der Plan bleibt zugeordnet, die Dauer beträgt 60 Minuten im Soll und 54 Minuten im Ist. |
| T09-05 | Nach automatischer Zwischenspeicherung bleiben die API-Summen bei 0 Einheiten und 0 Minuten. Titel, Dauer und Uhrzeit bleiben beim Neuladen erhalten. Nach Fortsetzung und Abschluss genau 1 Einheit und 54 Minuten. |
| T09-06 | Fremdes Konto erhält für Lesen HTTP 404, für Ändern und Löschen jeweils 403. Eigene Korrektur auf 49 Minuten aktualisiert Vergleich und Statistik. Nach bestätigter Löschung sind die letzten sieben Tage leer, der ältere Lauf bleibt erhalten. |
| T09-07 | Der Trainer antwortet am Protokoll. Das Mitglied öffnet den Hinweis „Neues Training-Feedback“ und liest am richtigen Protokoll die Antwort. Das fremde Konto sieht keinen Link dazu. |
| T09-08 | Privater Status bleibt verborgen. Nach Änderung auf Trainerfreigabe sieht der Trainer den Status ohne private Notiz und darf ihn nicht beenden. Das fremde Konto erhält 403. Ein künftiger Zeitraum lässt den heutigen Status bestehen. Abbruch und Bestätigung von „Status beenden“ geprüft, die Historie enthält den beendeten Zeitraum. |
| T09-09 | Fußball heute mit 49 Minuten und ein über die App-API angelegter Lauf vor elf Tagen mit 27 Minuten ergeben 76 Minuten. Web zeigt bei 30 Tagen je 50 Prozent der Einheiten und nach Sportfilter nur den Lauf mit 100 Prozent. Bei sieben Tagen ist der Lauf-Filter leer und nach Rücksetzen bleibt nur Fußball. API-Summen vor und nach Löschen für 7 und 28 Tage gegengeprüft. |

### Bestätigte Fehler und Korrekturen

- T09-05. `LogCreate.vue` überschrieb beim erneuten Öffnen über dieselbe Plan-Einheit den gespeicherten Titel mit dem Vorlagentitel. Der Browser reproduzierte dies vor der Änderung. Die Vorlage wird jetzt nur bei der ersten Auswahl oder beim Wechsel auf eine andere Einheit übernommen.
- T09-08. `TrainingAvailabilityController` beendete beim Eintragen eines späteren Zeitraums auch die heutige Verfügbarkeit. Browser und zwei PHP-Tests reproduzierten den Fehler. Getrennte Zeiträume bleiben erhalten. Bei überlappendem künftigen Ersatz endet der vorherige Zeitraum am Vortag des neuen Beginns. Der aktive Status bleibt auch mit 25 künftigen Einträgen innerhalb der auf 24 begrenzten Historie sichtbar. Geprüft mit simuliertem Tageswechsel.
- T09-08. Entgegen dem Zugriffsziel der [Testcheckliste](../Airmius_Testcheckliste_Web_App_2026-09-29.md) erlaubte bereits ein früheres Trainingsprotokoll nach Teamaustritt weiterhin den Abruf des aktuellen Status. Vorher HTTP 200, danach 403. Beim Rollenwechsel vom Trainer zum Spieler bleiben nur Teamfreigaben sichtbar. Für den Statuszugriff zählt die aktuelle Teamzuordnung. Die Berechtigung am früheren Protokoll selbst blieb unverändert.

### Ausführung und Grenzen

- `node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/training.config.cjs tests/Browser/training-day-live.spec.mjs` mit getrennten Filtern für T09-01/02, T09-03 bis 07 und 09 sowie T09-08. Die lokale Konfiguration gehört zur isolierten Testinstanz. Die Spec nutzt standardmäßig die Browser-QA-Fixture. Die Screenshots für Einheit, Feedback, Auswertung, Fähigkeiten, Aktivität und Traineransicht bleiben lokal.
- PHP 8.4.27 mit PHPUnit 11.5.56, `--do-not-cache-result`, Testumgebung und SQLite im Arbeitsspeicher. 68 Tests, 1015 Assertions erfolgreich. Unter `tests/Feature` liefen TrainingLogApiCrudTest, TrainingPlanPublicationVisibilityTest, TrainingWorkflowIntegrationTest, TrainingPrivacyBoundaryRegressionTest, TrainingAvailabilityApiTest, TrainingAnalyticsApiTest, TrainingExerciseLibraryTest, TrainingSessionApiTest, MobileSportProfileApiTest, MobileSportIntegrationApiTest, TrainingPlanApiCrudTest, CapacityBookingRuleServiceTest, ManualSportActivityTest, WebSportProfilePrivacyTest und SportProfileScoutApiTest. Zwei Startwarnungen zu veralteten PHP-Session-Einstellungen. `node --test --test-concurrency=1 tests/Frontend/gymSession.test.mjs` bestand alle fünf Tests.
- Der zentrale Flutter-Lauf bestand alle 26 Tests in `mobile/airmius_mobile/test` für training_live_workout_widget, training_draft_store, training_plan_completed_logs, training_plan_evaluation, training_plan_list_toolbar, training_instant, training_count_labels und free_run_draft_store (jeweils `_test.dart`). Keine neue Geräteabnahme oder durchgehende App-Navigation in dieser Runde.
- Die Web-Prüfung umfasst den zugewiesenen Wochenplan und die Fortsetzung eines Entwurfs. Andere Zeitraster, Verwerfen, verschachtelte Änderungen bestehender Zeiträume, nachträgliche Wiederherstellung verkürzter Zeiträume, externe Anbieter, KI, realer Versand und zusätzliche Familien- oder Sponsorrollen bleiben außen vor. Keine Änderung vorhandener Produktivdaten.

## 14.12.2026 · Runde 10 · Challenges und Auszeichnungen

T13-06 verbindet eine abgeschlossene private Trainingseinheit mit der Anzeige der Auszeichnung im Web und in Flutter. Eine erneute Verarbeitung desselben Ereignisses verändert weder Punkte noch Benachrichtigungen. Das fremde Konto erhält keinen Zugriff. Die übrigen T09-Prüfungen haben ihren bisherigen Status. [Testergebnisse](../TEST_RESULTS.md)

**Ergänzung zu T09-05, 14.12.2026.** Lokale Uhrzeiten werden beim Speichern als UTC-Zeitpunkte übertragen. Alle sechs Webläufe mit Winter- und Sommerdatum in Paris und New York bestanden. In Flutter prüfen zwei Tests die Umrechnung einschließlich Datumswechsel. Die Geräteabnahme bleibt offen.

**Gemeinsame Nachprüfung am 14.12.2026, Runde 4.** T09-01. Ein neues synthetisches Konto legte Fußball privat im Flutter-Client an. Im Web blieben beim Wechsel aus der Übersicht die Sportarten auswählbar. Das Ändern der Erfahrung von Elite auf Erfahren behielt die Sichtbarkeit. Tennis wurde öffentlich hinzugefügt. Der Client las beide Einträge zurück, ein anderes Vereinskonto sah nur Tennis. Browserprüfung auf drei Breiten in DE, EN, FR und AR, ergänzt um Rollen- und Suchtests. [Testergebnisse](../TEST_RESULTS.md).

**Gemeinsame Nachprüfung am 14.12.2026.** T37-01 und T37-10 liefen inzwischen im Browser auf drei Bildschirmgrößen durch. T37-10 wurde zusätzlich mit dem Flutter-API-Client und demselben lokalen Laravel-Backend geprüft. Bei erneuter Übermittlung des Trainings erhielt der Client dieselbe Protokoll-ID und der Wochenzähler stieg um eins. Das Feedback des Trainers war in beiden Sitzungen lesbar. Für den Wiederholungsknopf im Gym Mode zählt das dekorative Symbol nicht mehr zum zugänglichen Namen. [Gemeinsamer Testbericht](../TEST_RESULTS.md).

14.12.2026 · Windows · c7b9165e1 mit lokalem Diff · synthetische Daten

## Ergebnis und Grenzen

- T09-01/02/10. API für privates Sportprofil, fremde Skills, Aktivitätsimport, Korrektur, Löschen, Kontotrennung und doppelte Importe geprüft. Keine echten Provider oder GPS-Aufzeichnungen. Freier Lauf in Flutter nur Entwurfsablage, GPS-Punkte und Ablauf.
- T09-03/04/05/06 und T15-03/04/05. Laravel prüft Zuweisung, Entwurf, Veröffentlichung, Leserechte, Log, Korrektur, Feedback und wiederholten POST mit identischer ID. Flutter prüft Fortsetzen, Pausen, Übungstausch und erneuten Versand mit identischem Inhalt und Schlüssel über einen simulierten Client. Getrennte Tests, kein gemeinsamer Geräte-Durchlauf.
- T09-08/09. Verfügbarkeit und Auswertung per API, abgeschlossene Logs und Planbewertung zusätzlich in Dart.
- T09-11. KI-Zugriff, doppelte Warteschlangenaufträge, hängende Verarbeitung und Flutter-Hinweis bei fehlendem Sportprofil. Keine KI-Aufrufe.
- T15-06/08/09. Kopie, Planeinheiten, Übungsbibliothek, Rechte und Sessions per API. Vorlagenauswahl und vollständige Bedienung in beiden Clients offen.
- T34/35/46. Konto-, Team-, Vereins- und Sichtbarkeitsgrenzen in ausgewählten Tests, fehlende Versanddaten, Offline-Wiederholung, leere Historie, verweigerte Katalogseite und schmale RTL-Ansicht. Kein vollständiger Familien- oder Sponsorenvergleich.
- T37-01 offen. Kein Start des vollständigen Browser-QA-Stacks mit Registrierung und Teambeitritt. Gerätewechsel, reale App-Navigation, Ladezustände und durchgängige Tastaturbedienung bleiben offen. Nächster Abgleich mit synthetischem Trainer und Sportler auf demselben isolierten Backend von der Web-Zuweisung über App-Abschluss bei verlorener Antwort bis zu genau einem Verlaufseintrag und freigegebenem Feedback.

## Lokale Nachweise

1. PHP 8.4.27, PHPUnit 11.5.56, APP_ENV=testing, SQLite :memory:, DB_URL leer, lokaler Vendor mit identischer composer.lock. php vendor/bin/phpunit mit folgenden Dateien unter tests/Feature (jeweils Endung .php).
   - TrainingLogApiCrudTest, TrainingPlanPublicationVisibilityTest, TrainingWorkflowIntegrationTest, TrainingPrivacyBoundaryRegressionTest, TrainingAvailabilityApiTest, TrainingAnalyticsApiTest, TrainingExerciseLibraryTest, TrainingSessionApiTest. 32 Tests, 425 Assertions.
   - MobileSportProfileApiTest, MobileSportIntegrationApiTest, TrainingPlanApiCrudTest, TrainingAiGenerationTest mit --filter "MobileSport|TrainingPlanApiCrud|stuck_worker|creation_is_queued". 21 Tests, 342 Assertions.
2. node --test tests/Frontend/gymSession.test.mjs. 5 bestanden. Temporärer Chromium-Aufbau mit lokalem Vue-SFC-Compiler, esbuild und Playwright, ohne App-Styles. GymMode mit owner 7 auf abgefangener Testseite montiert, leere Historie, sessionStorage mit ausstehendem Satz, jeweils leerer oder gültiger Schlüssel. Öffnen, Tab, Warnung und Erhalt ohne POST bzw. ein simulierter POST und Entfernung, Escape. Vor Korrektur fehlte die Warnung beim Öffnen. Danach alle sechs Varianten bei 1280/768/360 × 800 bestanden, 360 mit Arabisch, RTL und 24 px Basisschrift. Keine visuelle Layoutabnahme. Erweiterte tests/Browser/gym-mode.spec.mjs nur mit node --check geprüft.
3. mobile/airmius_mobile, flutter test --no-pub --concurrency=1 --reporter expanded mit test/{free_run_draft_store,training_live_workout_widget,training_draft_store,ai_training_error,training_plan_completed_logs,training_plan_evaluation,training_plan_list_toolbar}_test.dart (Dateien einzeln angegeben). 21 bestanden, darunter Arabisch mit großer Schrift. Offline-Auflösung erzeugte die Paketkonfiguration mit process 5.0.5 und webdriver 3.1.0, Windows-Plugin-Symlinks wegen fehlendem Entwicklermodus blockiert. Lockdatei wiederhergestellt. Kein nativer Build.
