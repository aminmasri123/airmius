# Mahlzeiten in Flutter · Runde 37

**15.12.2026 · Lokaler Arbeitsstand chat-upload-hotfix · T35-01, T35-02 und T35-12**

## Befund und Nachprüfung

- **T35-12** Die ersten Widget-Gegenproben scheiterten bei Abbruch ohne Rückfrage und nach einer abgelehnten Bearbeitung. Der Editor hatte den Entwurf vor der HTTP-Antwort geschlossen. Jetzt schützt `DraftLeaveGuard` Textfelder und Mahlzeitenart beim Abbrechen, Tippen außerhalb und System-Zurück. Weiterbearbeiten erhält den Inhalt, Verwerfen löst keinen Schreibzugriff aus. Ein unveränderter Dialog schließt direkt. Beim Speichern sind Änderungen und Verlassen gesperrt. Ein simulierter Fehler 422 zeigte die Rückmeldung im offenen Editor, anschließend gelang die Korrektur. Ein Rezept ließ sich nach einer simulierten 503 mit identischem Inhalt und identischer `submission_id` erneut senden. Während der offenen Anfrage blieben Tag und Dialog erhalten.
- **T35-01** Vor der Änderung erzeugten leere Kalorien einen Schreibversuch mit null Kilokalorien. Fehlerhafte Eingaben konnten zu null werden, Bruchteile bei ganzen Feldern wurden gerundet. Nun bleiben unzulässige Eingaben mit einem Feldhinweis sichtbar. Geprüft wurden Leerzeichen, negative Eingaben, Text, NaN, Infinity, Kommawerte und Überschreitungen. Die Obergrenzen von 20000 kcal, 1000 g Protein, 1500 g Kohlenhydraten, je 1000 g Fett und Zucker, 300 g Ballaststoffen und 10000 ml Wasser wurden im verbundenen Lauf gespeichert und erneut abgerufen. Ein einzelnes Emoji war als Titel zulässig. Explizite null Kilokalorien deckt der lokale Widgetfall ab.
- **T35-02** Der Flutter-Editor hat einen Titel mit 160 und Notizen mit 1200 Unicode-Codepunkten einschließlich Umlaut, Akzenten, Emoji, arabischer Schrift und langen Wörtern gespeichert. Je ein weiteres Zeichen blockierte den Schreibversuch. Tagesliste und erneut geöffneter Editor zeigten die vollständigen Werte. Das anschließende PATCH enthielt ausschließlich die korrigierten Kalorien und die ausdrücklich geleerte Notiz. Unveränderte Felder wie Datum, Training und Zutaten blieben unberührt.
- **Datum und Wechsel** Die App erzwang den Gerätetag am 15.12., während im synthetischen Profil mit `Pacific/Kiritimati` bereits der 16.12. war. Erstaufruf und „Heute“ überlassen die Tageswahl dem Server. Der ausgewählte Tag bleibt während der Bearbeitung und beim erneuten Abruf nach dem Speichern gebunden. Geprüft wurden Anlegen am Vortag, Wechsel zu Trinken und zurück, erneute Bearbeitung, nächster Tag und wieder Vortag. Der geladene Eintrag besaß lesbare Erstellungs- und Änderungszeitstempel. Tagessumme und letzte Zeile der Woche stimmten bei 475 kcal, 8,5 g Protein und 220 ml überein. Der lokale Widgetfall simuliert zusätzlich den Wechsel vom 30. auf den 31. März bei offenem Dialog und navigiert zum 29. März.
- **Barcode** Eine Cursorverschiebung im Mengenfeld überschrieb zuvor die manuelle Korrektur von 359 auf 360 kcal. Die Neuberechnung erfolgt jetzt bei tatsächlicher Mengenänderung. Der Test prüft ungültige Mengen, den separaten Produktnamen mit seiner Grenze von 120 Zeichen bei einem 160 Zeichen langen Mahlzeitentitel und den erneuten Abruf von `,5` als `0.5 g`. Kamera und Produktabfrage sind simuliert.

## Wiederholung und Grenzen

Windows, Flutter 3.47.8, Dart 3.13.7 und PHP 8.4.27. Der Test verwendet logische Breiten von 390, 768 und 1440 Pixeln. Der verbundene Lauf nutzte 390 Pixel. Die lokale Laravel-Instanz lief ausschließlich auf `127.0.0.1:44936` mit eigener SQLite-Datei unter `tmp/qa35website-app`, `TEST_TOKEN=qa37nutrition`, Mail im Speicher und deaktivierter KI. Der lokale, nicht versionierte Spiegel nutzte die Anwendungsdateien des Checkouts und einen angepassten `seed-plans` mit einem frischen Sportlerkonto in `Pacific/Kiritimati`. Die Variable `QA_NUTRITION_R37` enthielt nur im Testprozess die synthetischen Fixture-Daten aus `BROWSER_QA_PLANS` mit `suffix`, `manager` und dem kurzlebigen `otherToken`. Der Test prüft zusätzlich den lokalen HTTP-Header `X-Airmius-Browser-QA`. Ohne diese Variable wird der verbundene Fall nicht registriert.

Aus `mobile/airmius_mobile` liefen folgende Prüfungen. Für den Filter mit senkrechten Strichen wurde unter Windows das Flutter-Tools-Snapshot direkt über Dart gestartet.

```text
flutter test --no-pub --concurrency=1 --reporter=expanded test/nutrition_meal_draft_test.dart test/nutrition_recipe_test.dart test/nutrition_barcode_test.dart
flutter test --no-pub --concurrency=1 --reporter=expanded test/widget_test.dart --name '^(nutrition|water|retry water|drink settings|meal deletion)'
flutter analyze --no-pub lib/core/airmius_api_client.dart lib/screens/nutrition_center_screen.dart test/nutrition_meal_draft_test.dart test/nutrition_recipe_test.dart test/nutrition_barcode_test.dart
```

**8/8 gezielte Tests einschließlich Laravel und 6/6 bestehende Tests bestanden.** Die Analyse der fünf Dart-Dateien ergab keine Befunde. Beim ersten verbundenen Aufruf befanden sich Controller und Trait zwischen zwei lokalen Änderungen. Nach der gemeinsamen Umstellung verschwand der Fehler mit der entfernten Methode `nutritionToday()` und die verbundenen Nachläufe bestanden.

Die Prüfungen gelten für diese App-Abläufe. Die drei bereichsübergreifenden Matrixfälle bleiben Teilnachweise. Physische Geräte, Betriebssystemwechsel, externe Lebensmitteldienste, Kamera-Hardware, KI-Bilderkennung und Prozessabbruch gehörten nicht zu diesem Lauf.

## Nachtrag am 15.12.2026 · T02-07 und T35-02

Im Datenschutzbereich kann die Person unmittelbar vor „Datenauskunft exportieren“ die Option „Ernährungstagebuch einbeziehen“ aktivieren. Der Hinweis nennt Mahlzeiten, Getränke und Notizen in der Datei. Die vier App-Sprachen verwenden eine einmalige, zunächst deaktivierte Auswahl. Nur bei ausdrücklicher Wahl ergänzt die App den GET-Aufruf von `/api/v1/privacy/export` um `include_nutrition=1`. Die Wahl wird beim Start der Anfrage verbraucht und weder gespeichert noch auf eine neue Sitzung übertragen. Ein abgebrochener Dateidialog öffnet keine Vorschau und meldet keinen Erfolg.

Zwei Gegenproben zeigten vor der Korrektur vertrauliche JSON-Daten nach der Abmeldung. Eine verspätete Fehlermeldung des Dateidialogs öffnete die Vorschau, eine schon angezeigte Vorschau blieb erhalten. Beide Widgettests bestanden anschließend. Die App prüft die Sitzung nach dem Dateidialog und vor dem Kopieren. Beim Sitzungswechsel schließt sie die zugehörige Vorschau. Die Tests simulierten Dateiauswahl, Abbruch, Fehler, Rücksetzen, Sperren des Vorschauweges und Sitzungswechsel. An ein Betriebssystem bereits übergebene Dateiinhalte und zuvor kopierte Zwischenablagen kann diese Prüfung nicht zurückholen.

Der verbundene Test nutzte frische synthetische Sitzungen in derselben Loopback-Umgebung, für diesen Lauf zusätzlich `teamToken` eines anderen Kontos. Der Flutter-Client legte am 29.03.2026 ein Getränk mit Unicode-Titel, Notiz, Menge und Zutat an. Standardexporte vor und nach der ausdrücklichen Wahl enthielten keinen Abschnitt `nutrition`. Der gewählte Export lieferte exakt den eigenen Eintrag mit lesbaren Sonderzeichen, Datum, Nährwerten und Zutat, ohne `user_id`, `submission_id` oder `submission_hash`. Die andere Person hatte eine leere Liste. Die Dateiauswahl im Widget wurde getrennt vom tatsächlichen API-Abruf geprüft.

```text
flutter test --no-pub --concurrency=1 --reporter=expanded test/privacy_nutrition_export_test.dart test/privacy_center_withdraw_test.dart test/privacy_consent_handoff_test.dart test/privacy_withdraw_dialog_test.dart
flutter test --no-pub --concurrency=1 --reporter=expanded test/widget_test.dart --name '^(privacy client|privacy center)'
flutter analyze --no-pub lib/core/airmius_api_client.dart lib/core/airmius_l10n.dart lib/screens/privacy_consent_center_screen.dart test/privacy_nutrition_export_test.dart
```

**10/10 gezielte Tests einschließlich Laravel und 2/2 bestehende Widget- und Clienttests bestanden.** Die abschließende Dart-Analyse der vier Dateien war ohne Befund. Ohne `QA_NUTRITION_R37` wird der verbundene Fall nicht registriert.
