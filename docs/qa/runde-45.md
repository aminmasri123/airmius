# Web und App · 15.12.2026 · Runde 45

**475 von 490 Fachfällen bestanden.** In der [Abnahmematrix](airmius-web-pruefmatrix.csv) sind weitere 14 Fälle teilweise belegt. Ein echter externer Login fehlt. Die Zahlen gelten über alle Prüfrunden. 26 Nachweise wurden aktualisiert. Der Vergleich erfasste 61 lesbare Arbeitsbäume. Alle 86 gefundenen Modulberichte sind in den 19 zentralen Berichten und ihren Ergänzungen berücksichtigt.

Von den [16 ursprünglich teilbelegten Fällen](parallel-16-r41.md) sind die [persönlichen Vereinsschlüssel und die Erstanlage](club-keys-r43.md) bestanden. Die automatische Rolle `club_owner` bleibt erhalten. Der Verein wird weiterhin unabhängig überprüft. Im Web sind die persönlichen Schlüssel in **Einstellungen → Sicherheit** erreichbar, in Flutter in der Kontoverwaltung. Die Berechtigung gilt für den ausgewählten Verein und den gewählten Lese- oder Schreibzugriff.

## Umfang des letzten Durchlaufs

Synthetische Daten unter Windows, sechs getrennte PHP-Prozesse, SQLite, lokal isolierte Browserinstanzen und ein Android-16-Emulator. Die drei zusätzlichen Prüfarbeitsbäume behandelten Verwaltung, Benachrichtigungen und Kontowechsel parallel. Die gemeinsamen Läufe prüften den zusammengeführten lokalen Stand. Fokussierte Wiederholungen sind nicht zur Zahl der Tests der jeweiligen Suite hinzugezählt.

| Prüfung | Ergebnis |
| --- | --- |
| Server | 4.517 bestanden, 4 übersprungen, 118.513 Zusicherungen in 204,8 Sekunden. Die generische Jetstream-API ist deaktiviert, die Registrierung aktiviert. Drei generische Tokenprüfungen und der Negativtest für abgeschaltete Registrierung entfielen. Zwei PHP-Startwarnungen zu veralteten Sitzungseinstellungen. |
| Flutter | 1.433 bestanden in 149 Sekunden. Analyse ohne Befund. |
| Web | 290 Node-Tests bestanden. Vite-Build im Modus browser-qa erfolgreich. |
| Edge | 3 Kontaktwahl, 6 Vereinsschlüssel und Vereinsgründung, 12 [Kontextwechsel und Suche](context-switch-r45.md), 1 [Verwarnungen](admin-lists-r45.md). Insgesamt 22 erfolgreich. |
| Android | [Kaltstart über das Systemfach](push-cold-start-r45.md), erneutes Ungelesen über eine getrennte API-Sitzung, Kontowechsel und verspätete Meldung. Lokale Einspeisung in die App. |
| Abdeckung | [1.610 von 2.395 Kombinationen](route-coverage-followup.md) aus HTTP-Methode und Pfad tatsächlich beobachtet. 25.190 zugeordnete Anfragen. [1.050 Oberflächendateien](ui-coverage-followup.md) erfasst. Alle 140 aktiven Inertia-Seiten über tatsächlich zurückgelieferte Komponenten nachgewiesen, einschließlich vier Fehlerseiten. |

## Kontaktsuche und Bedienung

**Nachrichten → Neue Konversation → Direkt oder Gruppe** öffnet die Auswahl. Die Suche findet Namen jenseits der früheren Grenze von 100 Kontakten. Bei bestehenden Gruppen lädt die Verwaltung nur Kontakte, die noch keine Mitglieder sind. Zwei oder mehr Personen können über mehrere Seiten ausgewählt werden. Im Web öffnet der Klick auf einen Direktkontakt wie bisher sofort den Chat. In der App bleibt ein zuvor aus einem Profil gewähltes Direktziel erhalten.

Das Web lädt beim Seitenaufruf keine gesamte Kontaktliste. Die beiden bestehenden Freundschaftsrouten liefern als JSON mit `choices=chat` höchstens 25 Kontakte mit ID und Name pro Seite. Die Antwort enthält Angaben zum Blättern, keine Adressen, Fotos oder Einladungslisten. Die normale Freundesansicht behält ihr bisheriges Antwortformat. Blocks in beide Richtungen gelten. Nur berechtigte Gruppenmitglieder dürfen die Liste um bestehende Teilnehmer bereinigen. Die Schreibprüfung beim Anlegen und Einladen bleibt separat. Gleichnamige Kontakte sind nach ID sortiert. Suchzeichen wie Prozent, Unterstrich und Ausrufezeichen werden wörtlich behandelt.

Die [PHP-Prüfung](../../tests/Feature/ChatContactChoicesTest.php) erhielt vor der Änderung 1.000 statt 25 Einträge. Jetzt sind bei 123 Kontakten nach zwei Blocks alle 121 erwarteten Kontakte genau einmal über fünf Seiten erreichbar. Im Messlauf mit 1.000 beidseitigen Kontakten wechselten sich erste Seite, letzte Seite und gezielte Suche ab. Pro Zugriffspfad gab es einen Warmlauf und 20 weitere Messungen. Für das 95. Perzentil zählt die 19. aufsteigend sortierte Zeit. Anfragen liefen nacheinander innerhalb des Laravel-Tests. Maxima schließen den Warmlauf ein.

| Zugriff | 95. Perzentil | Max. Datenbankzeit | Max. Abfragen | Max. JSON-Größe |
| --- | ---: | ---: | ---: | ---: |
| Web | 3,50 ms | 1,00 ms | 5 | 929 Byte |
| App-API | 2,95 ms | 0,73 ms | 2 | 929 Byte |

Die Werte gelten für diesen Datenbestand ohne Transportweg, konkurrierende Produktion oder echtes Mobilfunknetz. Sie erlauben keine Aussage zur Höchstzahl gleichzeitiger Nutzer. Der [Edge-Test](../../tests/Browser/chat-contacts-live.spec.mjs) erreichte den späten Kontakt bei 320 × 640, 720 × 360 und 1.440 × 900. Er prüfte die Mehrfachauswahl, eine verzögerte Antwort, einen simulierten Fehler und den Abbruch ohne Erzeugung eines Chats. Der [Flutter-Test](../../mobile/airmius_mobile/test/chat_contact_picker_test.dart) überprüfte zusätzlich die Wiederholung der Suche, das vorbelegte Direktziel und die Gruppeneinladung bei 320 × 640 mit lokalem Transport. Er deckte eine verdeckte Auswahlrückmeldung auf. Die interaktive Liste zeichnet nun auf einer eigenen Material-Fläche.

Für Wiederholungen in der isolierten Testumgebung dienen `php scripts/qa-php-parallel.php 6 --observe-routes`, `node --test --test-concurrency=4 tests/Frontend/*.test.mjs`, `flutter test --no-pub` und `flutter analyze --no-pub`. Flutter in `mobile/airmius_mobile` starten. Die Kontaktsuche lässt sich separat mit `QA_CHAT_METRICS=1` für den PHPUnit-Test messen. Für den Edge-Nachweis lokal im Modus `browser-qa` nach `tmp/browser-qa-chat-contacts/public/browser-qa-build` bauen und `node node_modules/@playwright/test/cli.js test -c tests/Fixtures/chat-contacts.config.cjs` ausführen. Die Konfiguration begrenzt den Server auf die lokale Schnittstelle.

## Verbleibende Fälle

| Fall | Beleg und offene Voraussetzung |
| --- | --- |
| T06-05, T06-10, T06-11 | Im Emulator öffnet ein echter Tipp nach Prozessende das Detail. Setzt die zweite Sitzung dieselbe Meldung wieder auf ungelesen, öffnet ein erneuter Tipp sie einmal. Für FCM, APNs, iOS und zwei physische Geräte fehlt der Zustellnachweis. |
| T15-01 | Der Test bestätigt Trainerrechte ab Antrag mit Entzug bei Ablehnung. Die Checkliste verlangt Freigabe vor Aktivierung. Die bisherige Regel bleibt bis zur Entscheidung bestehen. |
| T33-21 | [73 Verwaltungswege](admin-lists-r45.md) zu 43 GET-Routen und Support abgeglichen. In Flutter sind Lager, OSS-Bericht, Verkäuferstandorte, Werbestatistik, Vereinsauszahlungen und Vereinskonten noch ohne nachgewiesene gleichwertige Ansicht. Weitere Exportvergleiche stehen aus. |
| T34-05, T34-10 | Ein alter Tab verdeckt private Daten, wenn nach einem Kontowechsel die neue Sitzung nicht bestätigt werden kann. Private Flutter-Bilder werden aus dem Cache entfernt. Ein Gerät ohne Verbindung und ohne Wechselsignal erfährt keinen zwischenzeitlichen Entzug. Weitere Rechtequellen, separate Medienwege und externe Dienste sind offen. |
| T35-01, T35-02, T35-04, T35-12 | Eingabegrenzen, Sonderzeichen, schmale Displays und Abbruch in ausgewählten Dialogen geprüft. Weitere Formulare, Exporte, Sprachen und Tastaturzustände bleiben offen. |
| T35-15 | [Kamera und Datei im Emulator](media-device-r44.md), [Standort](location-device-r41.md) und erneut lokale Flutter-Tests. Physische Geräte und iOS fehlen. |
| T36-02, T36-11 | Routen und Dateiinventar mit Praxisproben ergänzt. Alle Bedienwege, Rollen und Persistenz sowie produktionsnahe Last fehlen. |
| T01-14 · blockiert | [Simulierter Login](social-login-r42.md) geprüft. Ein isolierter echter Anbieter mit eingerichteter Rückleitung fehlt. |

## Einführung

Der Stand bleibt lokal. Der Gesamtpatch enthält die früheren Runden. Das Differenzpaket gilt ausschließlich für den unveränderten Stand von Runde 44. Den bereits aktualisierten Arbeitsbaum nicht nochmals patchen.

Den Server vor Web und App aktualisieren. Die neue App benötigt das Antwortformat der Kontaktsuche und die zuvor ergänzte Dateiroute. Gemeinsamen Cache bereitstellen und die Push-Migrationen aus den Runden 36 und 40 vor der ersten Nutzung der neuen API abschließen. Bisher ungebundene Registrierungen werden erst nach dem nächsten angemeldeten Abgleich wieder genutzt. Bereits ausstehende ungebundene Sendungen werden übersprungen. Die Meldungen im Postfach bleiben erhalten. Bei der externen Anmeldung muss eine bereits verwendete E-Mail-Adresse ausdrücklich mit dem vorhandenen Konto verknüpft werden. Die [Hinweise zu bestehenden Integrationsschlüsseln](club-keys-r43.md) gelten weiterhin. Kein iOS-Build und keine Veröffentlichung in dieser Runde.
