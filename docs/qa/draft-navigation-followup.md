# T35-12 · Abbruch und Zurück

Stand 15.12.2026, Runde 33 im lokalen Arbeitsbaum unter Windows. **Teilbelegt**. Die Matrix nannte bisher die [Gastbewerbung](module-01.md) und die Android-Aufgabe. Die [Challenge-Prüfung aus Runde 22](module-18.md) belegte Zurück innerhalb des Assistenten. Ein Wechsel zu einem anderen Entwurf, das Schließen des Editors und die Rückkehr zum Profil oder Training waren damit noch offen.

## Befunde und Bedienabläufe

| Oberfläche | Bestätigter Ausgangsbefund | Nachweis nach der Änderung |
| --- | --- | --- |
| Challenge im Web | Der Schließen-Button rief direkt `resetForm()` auf. Bearbeiten einer anderen Challenge überschrieb ein offenes Formular. | Neues Formular mit Text, einen Schritt vor und zurück. Die Eingabe bleibt erhalten. Abgebrochener Wechsel zu den Badges, abgelehntes Neuladen und abgebrochenes Schließen erhalten denselben Text. Beim Wechsel zum bestehenden Entwurf zunächst weiterbearbeitet, anschließend bewusst verworfen. Auch die Änderung des gespeicherten Entwurfs verworfen und den alten Titel erneut geöffnet. Keine schreibende Challenge-Anfrage, eine unveränderte Challenge in der API-Liste und ein leeres neues Formular. |
| Gym-Modus im Web | `open()` setzte nach Minimieren den Namen und die Satzanzahl zurück. Eine noch nicht hinzugefügte Übung konnte verloren gehen. Auch die Zusammenfassung wurde verlassen. | Escape, erneutes Öffnen, unveränderter Name und ein ausgewählter Satz. Bei weiterer Übung Minimieren und Zurück mit beiden Entscheidungen geprüft. Die Notiz bleibt beim Minimieren der Zusammenfassung erhalten. Erst der bestätigte Abbruch verwirft die Einheit. Nach Neuladen leerer Editor und leere Trainingsliste. Kein Schreibaufruf an die Trainingslogs. |
| Persönliches Profil im Web | Beim Reiterwechsel entfernte `v-if` das geänderte Formular. | Wechsel von Profil zu Adresse abgebrochen, Text mit Emoji erhalten. Wechsel bestätigt und Profil wieder geöffnet. Der ursprüngliche Name steht im Feld. Nach manueller Rückkehr zum Ausgangswert ist der Wechsel direkt möglich. Kein POST an die Profilaktualisierung. |
| Flutter · Challenge | Die Route ließ sich nach Bearbeiten direkt verlassen. | System-Zurück über die Widget-Bindung mit „Weiter bearbeiten“, danach Zurück-Pfeil und „Verwerfen“. Erneutes Öffnen zeigt den ursprünglichen Titel. Zurück nach manueller Rückkehr zum Ausgangswert geht ohne Rückfrage. |
| Flutter · Trainingsprotokoll | Beide Abbruchschaltflächen schlossen das Dialogformular unmittelbar. | Titel einer vorbefüllten Einheit geändert. Schließen oben und weiterbearbeiten, dann System-Zurück mit Verwerfen. Über die Schaltfläche für einen neuen Eintrag wieder geöffnet und ursprüngliche Vorgabe geprüft. Das unveränderte Formular unten abgebrochen. |
| Flutter · Persönliches Profil | System-Zurück und „Abbrechen“ verließen das geänderte Profil ohne Hinweis. | Bearbeitung nach System-Zurück fortgesetzt. Danach explizit „Abbrechen“ und „Verwerfen“, wieder geöffnet und den unveränderten Vornamen geprüft. Beim nächsten Abbruch ohne Änderung entfällt die Rückfrage. |

[Web-Hinweis](../../resources/js/composables/useDraftLeave.js) und [Flutter-Dialog](../../mobile/airmius_mobile/lib/widgets/draft_leave_guard.dart) unterscheiden unveränderte und bearbeitete Formulare. Die Bestätigung versendet keine Eingaben. Die Flutter-Tests protokollieren Schreibversuche am lokalen Testtransport und bestätigen für alle drei Abbrüche das Ausbleiben einer Übermittlung. Die neuen Vergleiche bleiben im Arbeitsspeicher. Im Gym-Modus bleibt die bisherige tab- und kontobezogene Ablage einer begonnenen Einheit bestehen. Eine noch nicht hinzugefügte Übung wird nur während der Lebensdauer der aktuellen Ansicht erhalten.

## Ausführung

Der eigene Testspiegel verwendete synthetische Konten, eine lokale SQLite-Datei in `tmp/qa15-learning`, `TEST_TOKEN=recruiting-r33`, ausschließlich `127.0.0.1:44916`, den geprüften Header `X-Airmius-Browser-QA: isolated-sqlite`, Test-Mailer und gesperrte externe Browseranfragen. Die folgenden Befehle beziehen sich auf die lokalen Hilfskonfigurationen der Prüfung.

```powershell
node tmp/qa15-learning/draft-build.mjs
node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/usability.config.cjs tests/Browser/usability-live.spec.mjs --grep "T35-12 |T35-14 "
node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/training.config.cjs tests/Browser/training-day-live.spec.mjs --grep "T35-12 "
node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/training.config.cjs tests/Browser/training-day-live.spec.mjs --grep "T35-01 " --project=smartphone
node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/playwright.config.cjs tests/Browser/challenge-progress.spec.cjs
node --test --test-concurrency=1 tests/Frontend/gymSession.test.mjs tests/Frontend/navigationUx.test.mjs
```

- Edge bei 1440 × 900, 768 × 1024 und 390 × 844. **6/6 T35-12** mit lokaler Laravel-Anwendung. Die Challenge-Erweiterung mit Link und Reload bestand im getrennten Nachlauf auf allen drei Breiten. Sie ist in den sechs Fällen einmal gezählt. **3/3** zusätzliche Konfliktprüfungen mit zwei Sitzungen und explizitem Laden der aktuellen Fassung. **1/1** erfolgreiches Speichern von Training und Profil mit Neuladen bei 390 Pixeln. Weitere **6/6** gemountete Vue-Fälle mit simulierten Antworten und **18/18** Node-Tests.
- In `mobile/airmius_mobile` bestand `flutter test --no-pub --concurrency=1 test/draft_navigation_test.dart test/profile_text_boundary_test.dart test/challenge_small_screen_test.dart test/challenge_progress_test.dart` mit **13/13**. Neue Fälle bei 360 × 740 für Challenge und Trainingsprotokoll sowie 390 × 844 für Profil. Dart-Analyse der sechs betroffenen Dart-Dateien ohne Befund.

## Offene Grenzen

Geprüft sind die beschriebenen Abbrüche und Wechsel. Browser-Zurück zwischen zwei bereits geladenen Einträgen desselben Inertia-Dokuments kann den üblichen Seitenwechsel umgehen und hat hier keinen vollständigen Nachweis. Die Browserwarnung beim Neuladen hängt von einer vorherigen Nutzerinteraktion und dem Browser ab. Kein Nachweis für Prozessabbruch, Systemgesten auf einem physischen Gerät, Betriebssystemwechsel oder alle anderen Formulare. Flutter nutzt in dieser Runde lokale Testtransporte. Keine neuen PHP-Regeln, keine produktiven Zugriffe und keine externe Zustellung.
