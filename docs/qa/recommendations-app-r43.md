# Empfehlungen und Bestätigungen in der App

15.12.2026 · Runde 43 · lokaler Arbeitsstand `chat-upload-hotfix` · Ergänzung zur [Webprüfung der Runde 42](profile-recommendations-r42.md).

## T36-02 und R30-38

Der zuvor ohne Aufrufer erfasste `profile_skill_recommendation_screen.dart` ist jetzt ein Produktweg. Im eigenen Profil führt der Reiter „Empfehlungen“ über „Empfehlungen und Skills“ zur Liste und zu den Entscheidungen. Die bisherigen Abzeichen bleiben erreichbar. Ein sichtbares fremdes Profil führt über dieselbe Schaltfläche zur Empfehlung und zu den bestätigbaren Fähigkeiten. Das gilt auch beim Einstieg in die Profilvorschau. Die Bedienung erfolgt nativ und gibt kein Sitzungstoken an einen Browser weiter.

| API-Pfad unter `/api/v1` | Ergebnis und Gegenprobe |
| --- | --- |
| `GET /users/{user}/profile-feedback` | Profilinhaber und Verfasser sehen offene Empfehlungen. Dritte erhalten nur freigegebene Einträge. Getrennte Prüfung der zweiten Seite nach zwölf offenen Einträgen, privater Sportarten, ausgeblendeter Fähigkeiten, Blockierung und eines geschützten Minderjährigenprofils. Keine privaten Notizen oder Kommentare im Antwortformat. HTTP-Cache mit `private, no-store`. |
| `POST /users/{user}/recommendations` | Verbindung mit drei lokalen Konten. Berechtigte Vereinsleitung reicht Texte mit 20 und 1000 Zeichen ein. Fremdes Mitglied bekommt keine Leitungsrolle angeboten. Eigene Empfehlung, vorgetäuschter Trainer, Leerzeichen, 19 und 1001 Zeichen abgewiesen. Wiederholung desselben Schlüssels nach Freigabe erzeugt keine neue Empfehlung. |
| `PUT /profile/recommendations/{profileRecommendation}/approve` | Fremdes Konto 403. Eigentümer bestätigt. Erneute Zustimmung bleibt erfolgreich. Späterer Ablehnungsversuch 409. Freigabe auch im Web sichtbar. |
| `PUT /profile/recommendations/{profileRecommendation}/reject` | Eigentümer lehnt eine zweite Empfehlung ab. Eine abgelehnte Empfehlung lässt sich nicht nachträglich freigeben. Änderungen und Punktewirkung erfolgen in derselben Datenbanktransaktion. |
| `POST /users/{user}/skills/{userSportSkill}/endorse` | 400 Zeichen zugelassen, 401 abgewiesen. Echte Teamtrainerrolle, falsche Rolle, Selbstbestätigung, fremder Profilbezug, privat gestellte Sportart und versteckte Fähigkeit geprüft. Die Wiederholung bleibt bei einer Bestätigung. Nur der Verfasser sieht die eigene Bestätigung als bereits ausgeführt. |

Die vier Änderungen verwenden gemeinsam mit dem Web den `ProfileFeedbackService`. Der bestehende Profilschutz, die Rollenprüfung und die Regeln für Minderjährige bleiben verbindlich. Die App prüft Profil und Sitzungszuordnung der Antwort. Bei Widerruf bzw. Kontowechsel verschwindet die geschützte Ansicht. Die vier Mutationen landen nicht in der Offline-Warteschlange.

## Eingaben und Bedienung

- T35-01 und T35-02. Bereinigte Unicode-Längen mit Umlauten, Akzent und Emoji. Langer Text ohne Leerzeichen. Eine simulierte fehlgeschlagene Übermittlung lässt den Text stehen. Der unveränderte erneute Versuch verwendet denselben Idempotenzschlüssel.
- T35-04. Flutter mit 125 % Schrift auf 320 × 640, 640 × 320, 768 × 1024 und 1440 × 900. Die Formulare wurden mit simuliertem Tastaturbereich bedient. Im Querformat ragte der gemeinsame Dialog beim Verwerfen um acht Pixel über den Rand. Nach Umstellung auf scrollbaren Dialoginhalt bestand der Nachlauf.
- T35-12. System-Zurück mit Verwerfen, Abbruch des Entscheidungsdialogs und Kontowechsel im offenen Entwurf ohne Übermittlung. Eigene Freigabe und Ablehnung über die tatsächliche Profilnavigation. Deutsch geprüft, Texte für Deutsch, Englisch, Französisch und Arabisch vorhanden.

## Ausführung

Der temporäre Spiegel `tmp/qa43profile` verwendete eine neue SQLite-Datei, eigenes Storage, lokale Test-Mailer, gesperrte Fremdverbindungen und ausschließlich `127.0.0.1:45213`. Als Grundlage dienten die isolierten Dateien aus dem bisherigen Profilspiegel mit angepasstem Ziel und Port. PHP 8.4.27 mit `TEST_TOKEN=qa43profile`, `APP_ENV=testing`, temporärem Schlüssel und SQLite `:memory:` für PHPUnit.

- **26/26, 568 Assertions** mit `php -d memory_limit=512M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --no-coverage` über `MobileProfileFeedbackTest`, `ProfileFeedbackFlowTest`, `MobileSportProfileApiTest`, `WebSportProfilePrivacyTest`, `SportProfileScoutApiTest`, `UserSportCvProfileTest` und `ProfileVisibilityTest` unter `tests/Feature`. Zwei bekannte PHP-Startwarnungen zu Sitzungseinstellungen.
- **3/3 Edge** mit örtlicher Kopie von `tests/Browser/profile-recommendations-live.spec.mjs`, lediglich Pfad und Port auf den eigenen Spiegel umgestellt. `node tmp/qa43profile/build.mjs` und `node node_modules/@playwright/test/cli.js test -c tmp/qa43profile/config.cjs profile43.spec.mjs`. Desktop 1440, Tablet 768 und Smartphone 390, beim Bestätigen zusätzlich 320 und 640 Pixel.
- **13/13 Flutter**, davon acht neue lokale Tests, ein verbundener Fall und vier bestehende Skill-Editor-Tests. Aus `mobile/airmius_mobile` mit gesetztem `QA_PROFILE_R43=1` den Befehl `flutter test --no-pub --concurrency=1 --reporter=expanded test/profile_feedback_test.dart test/profile_skill_editor_test.dart` ausgeführt. Der reguläre Lauf benötigt keinen Server. `dart analyze` der drei Profilbildschirme, des API-Clients, des Service-Containers, des Entwurfsschutzes und der neuen Testdatei ohne Befund.
- Für den verbundenen Fall im temporären Spiegel zuerst über `seed-workspace` drei neue Konten erstellen. Dem Mitglied A eine sichtbare Testfähigkeit zuweisen. `tmp/qa43profile/profile.json` enthält den synthetischen Login der Leitung als `slug`, die ID von Mitglied A als `id` und die ID der Nutzerfähigkeit als `skillId`. Der Test prüft den isolierten HTTP-Header und meldet das Mitglied A, die Leitung und Mitglied B getrennt über den unveränderten App-Anmeldeweg an und wieder ab. Wiederholungen benötigen neue Daten. Die lokalen Hilfsdateien und Zugänge gehören nicht zum Produkt.

Die Widgets und der HTTP-Transport wurden getrennt geprüft. Kein Mobilgerät, kein öffentliches Netzwerk, kein Provider-Versand, keine parallele Datenbanklast und keine vollständige Prüfung aller Sprachrichtungen. Die übrigen Oberflächen von T35 und T36-02 bleiben eigenständige Prüfaufgaben.
