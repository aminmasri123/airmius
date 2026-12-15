# Web und App · 15.12.2026 · Runde 48

**475 von 490 Fachfällen bestanden.** 14 Fälle sind teilweise belegt. Bei T01-14 fehlt eine echte Anmeldung beim externen Dienst. Diese Runde aktualisiert 20 Nachweise in der [Prüfmatrix](airmius-web-pruefmatrix.csv). Alle 61 Arbeitsbäume waren verfügbar. Die 19 zentralen Modulakten berücksichtigen die 86 vorgefundenen Modulberichte.

## Was Benutzer prüfen können

| Bereich | Ergebnis |
| --- | --- |
| [Konten](admin-users-r48.md) | Nutzer oder Mitglieder filtern und auf Seite zwei eine Akte öffnen. Speichern und Abbrechen erhalten den Rückweg. Der Wechsel auf die zweite Seite der Inaktiven aktualisiert den richtigen Ausschnitt. Reguläre Administratoren dürfen die Bearbeitungsdaten eines Superadmins weder öffnen noch ändern. |
| [Rollen](admin-roles-r48.md) | Die letzte Zuweisung auf Seite drei entziehen. Die Liste kehrt zur zweiten Seite zurück. Bei erneuter Zuweisung in Flutter steigt der Zähler wieder von 40 auf 41. Geschützte Rollen bleiben gesperrt. Offline werden Änderungen an Berechtigungen nicht zur späteren Übermittlung gespeichert. |
| [Sportarten und Punkte](admin-sports-r48.md) | Eine in Fähigkeiten oder der Partnersuche verwendete Sportart bleibt vor dem Löschen geschützt. Symbolwechsel erhält die Vergabe des Abzeichens. Beim Wechsel der Punktegruppe bleiben Entwürfe erhalten. Die drei Kataloge wurden mit je 151 Einträgen geprüft. |
| Chat | Kurznamen, Profilbilder, Gruppenrollen, Lesestatus und die eigene Stummschaltung bleiben verfügbar. Kontoeinstellungen, Anschrift, Geburtsdatum und die E-Mail-Adresse anderer gehen nicht mehr als Teil ihrer Chatidentität an den Client. Der Webchat überträgt für andere Teilnehmer nur die Rolle aus dem Mitgliedschaftsdatensatz. Beim Einladen wird keine Mitgliederliste an den Eingeladenen übermittelt. |

## Chat unter Last

Die [Regressionstests](../../tests/Feature/ChatReadModelTest.php) zeigten vor der Korrektur zusätzliche Felder aus dem Kontoprofil, fremde persönliche Zeitpunkte und 318 Datenbankabfragen bei 50 Nachrichten mit je einer Reaktion. Dasselbe Szenario brauchte im Nachlauf 14 Abfragen bei einer wie bei 50 Nachrichten. Die Antwort bei 50 Nachrichten sank von rund 181 KB auf rund 31 KB. Die Inhalte der 50 Nachrichten und die Reaktionen blieben erhalten. Bei gleichen Zeitstempeln entscheidet zusätzlich die Nachrichten-ID über die Reihenfolge. Die App liest die Identität pro Anfrage einmal aus, die jeweilige Rolle bleibt an die Gruppe gebunden. Web und API prüfen die Tippanzeige für höchstens 250 Mitglieder pro Cacheabfrage.

Der [optionale Messlauf](../../tests/Fixtures/ChatHistoryProfileTest.php) legte 10.000 Nachrichten und 10.000 Reaktionen im Arbeitsspeicher an. Jede Reihe umfasst einen Aufwärmabruf und 20 weitere Abrufe mit Prüfung aller 50 IDs und Reaktionen. Das 95. Perzentil ist der 19. Wert der 20 aufsteigend sortierten Zeiten. Alle 245 Prüfungen bestanden.

| Ausschnitt | Median in ms | 95. Perzentil in ms | Maximum in ms | Abfragen höchstens | Antwort höchstens in Byte |
| --- | ---: | ---: | ---: | ---: | ---: |
| Erste Seite | 37,52 | 54,52 | 78,90 | 14 | 35.370 |
| Seite 100 | 51,10 | 75,26 | 76,66 | 14 | 35.469 |
| Seite 200 | 55,42 | 74,72 | 82,42 | 14 | 35.099 |
| Neu seit einer Nachrichten-ID | 20,83 | 34,36 | 40,94 | 12 | 33.312 |

Gemessen wurden Serververarbeitung und JSON-Ausgabe mit SQLite im Speicher, drei Testkonten und synthetischen Nachrichten. Netz und Aufbau des Datenbestands sind ausgenommen. Die Ergebnisse erlauben keine Aussage zur Nutzermenge im produktiven Betrieb auf Hostinger.

## Gemeinsame Web- und App-Prüfungen

Alle 20 Chat-Szenarien in Edge bestanden, je zehn bei 1.440 × 900 und 390 × 844. Sechs dieser Läufe verwenden zusätzlich den Flutter-Client am gleichen lokalen Laravel-Server. Erprobt wurden Direktnachrichten, Anfragen, der Gruppenbeitritt ohne alte Nachrichten, Rollenwechsel, erneutes Senden ohne Duplikate, Stummschaltung, Lesestatus, Sperren, Austritt und Löschung. Die Echtzeitprobe verwendet kontrollierte Ereignisse. Eine produktive Socket-Verbindung war kein Teil des Tests.

Beim ersten Durchlauf lief die Navigation mit mehreren gleichzeitig geöffneten Chats in den Zeitablauf. Der lokale PHP-Testserver nutzt unter Windows den vorhandenen Opcode-Cache für kompilierte PHP-Dateien. Der Nachlauf blieb innerhalb der bisherigen Grenze. Ein weiterer Test verglich ein vom Server optimiertes WebP mit dem ursprünglichen PNG. Er prüft nun die vollständige Vorschau und den Download auf identische Bytes, den Dateityp, den Namen der WebP-Datei und die Zugriffsrechte. Beim PNG-Pfad bleibt der Vergleich mit den Originaldaten bestehen. In dieser Runde wurde der WebP-Pfad ausgeführt.

Zusätzlich liefen 15 Browserfälle zu Konten, Rollen und Katalogen. Sechs davon waren mit Laravel verbunden, neun verwendeten simulierte Antworten. Eine weitere Flutter-Probe stellte eine in Edge entzogene Rolle über den lokalen Server wieder her. Widget- und PHPUnit-Teilmengen werden nicht noch einmal zum Gesamtlauf addiert.

## Fester Prüfstand und parallele Arbeiten

Im gemeinsamen Arbeitsbaum änderten sich während der Prüfung der Trainerantrag, die dazugehörigen Mails und Tests sowie ein weiterer Teamtest. Die Testkopie für den Abschlusslauf wurde aus Runde 47 und den eigenen Änderungen dieser Runde erstellt. Der [Gesamtstand](AIRMIUS_WEB_ABNAHME.md) und die 20 aktualisierten Nachweise beziehen sich auf diese isolierte Fassung. Sie enthält weiterhin die bisherige sofortige Trainerrolle. Die parallel bearbeitete Regel im gemeinsamen Arbeitsbaum gewährt neuen Antragstellern die Trainerrolle erst nach Genehmigung. Diese Produktänderung ist nicht Bestandteil des Gesamt- oder Differenzpakets.

Zwei ältere Tests in der gemeinsamen Arbeitsfassung erwarteten noch die bisherige sofortige Rolle. Der separate Prüfpatch `Airmius-Trainerfreigabe-Tests-Runde48.patch` enthält ausschließlich die beiden angepassten Tests für den parallel bearbeiteten Trainerstand. Dort müssen offene Anträge ohne Trainerrolle bleiben und das Cockpit muss 403 zurückgeben. Die vorhandenen Prüfungen für Freigabe und Ablehnung bleiben bestehen. Die beiden Teständerungen sind im gemeinsamen Arbeitsbaum enthalten. Den Prüfpatch nicht auf die bisherige sofortige Rollenvergabe anwenden. Bei der separaten Gegenprobe im gemeinsamen Arbeitsbaum bestanden 46 Tests mit 3.682 Zusicherungen, darunter Trainer, große Teams, SMTP, Lokalisierung, Freigabe und der Test für die Bindung der Mitgliederbearbeitung an die bestehende Sitzung. Diese Teilprüfung ersetzt den Gesamtlauf nach dem Zusammenführen beider Stände nicht.

## Gemeinsamer Abschlusslauf

| Prüfung | Ergebnis |
| --- | --- |
| Laravel | Sechs parallele Prozesse. 4.567 reguläre Tests bestanden mit 119.902 Zusicherungen. Vier bedingte Fälle bestanden mit separater Konfiguration. |
| Web | 294 Frontend-Tests bestanden. Web-Build in 28,0 Sekunden. Die 294 Tests liefen nach dem Abgleich der CSV-Dateien noch einmal erfolgreich im gemeinsamen Arbeitsbaum. |
| Flutter | 1.480 Tests bestanden. Analyse ohne Befund. Debugpaket für Android x64 erstellt. Kein Gerät über ADB verbunden und keine Ausführung auf iOS. |
| Abdeckung | 25.496 zugeordnete Anfragen in bestandenen Tests. 1.636 von 2.408 [HTTP-Methoden und Routen](route-coverage-followup.md) beobachtet. 140 [Webantworten](ui-coverage-followup.md) nachgewiesen, darunter vier erwartete Fehlerseiten. |
| Zeit | 315,6 Sekunden für den gemeinsamen Lauf inklusive separater Konfiguration. Browserprüfungen, Android-Build und Messreihe zusätzlich. |

Der Erstlauf meldete sechs Fehler. Zwei betrafen die parallele Trainerregel. Beim ersten lokalen SMTP-Start kam keine Bereitschaftsmeldung. Der SMTP-Test bestand in weiteren Läufen, die Ursache des ersten Ausfalls ist offen. Der Vertragstest für die Mitgliederbearbeitung erwartet jetzt den vor der Änderung gebundenen Client und die Prüfung des Sitzungstokens. Das Beispiel für die Symbolklasse ist an die Eingabe gebunden. Der Rollendialog nutzt den übersetzten Text „Aktualisieren“. Die Übersetzungs- und Freigabeprüfung bestanden danach. PHP meldete zwei veraltete Sitzungseinstellungen. Die Android-Abhängigkeiten file_picker, mobile_scanner und package_info_plus melden eine Kompatibilitätswarnung für künftige Kotlin-Builds.

## Wiederholung

1. Im isolierten Checkout ohne Umgebungsdateien, DB-URL oder Konfigurationscache die installierten Abhängigkeiten und das Flutter-SDK über `FLUTTER_ROOT` bereitstellen. `php scripts/qa-local.php` startet den gemeinsamen Lauf. Der Abschlusslauf verwendet `phpunit-0e8fb16d899b`.
2. Im selben lokalen Testmodus mit SQLite im Speicher `php vendor/phpunit/phpunit/phpunit tests/Fixtures/ChatHistoryProfileTest.php` ausführen. Für die kleinere Messung `AIRMIUS_QA_CHAT_PROFILE=1` setzen und `tests/Feature/ChatReadModelTest.php` ausführen.
3. Für die verbundenen Tests lokal im Modus `browser-qa` bauen. Nach der initialen Einrichtung von `scripts/browser-qa.mjs` die isolierte Instanz mit `node scripts/browser-qa.mjs migrate` aktualisieren. `AIRMIUS_QA_FLUTTER_BRIDGE=1` und `CI=true` setzen. In Playwright `tests/Browser/chat-lifecycle-live.spec.mjs` und `tests/Browser/community-bridge.spec.mjs` mit `--grep "T05-|T36-07" --project=desktop --project=smartphone` starten. Diese Runde nutzte Edge mit einem Prozess und der lokalen Adresse `127.0.0.1:43211`. Die Tests erstellen synthetische Konten. Keine Produktivzugänge erforderlich.

## Was zur vollständigen Abnahme fehlt

| Fälle | Fehlender Beleg |
| --- | --- |
| T01-14 | Anmeldung und Abbruch bei einem eingerichteten echten externen Anbieter. |
| T06-05, T06-10, T06-11 | Push-Zustellung über FCM und APNs auf zwei Geräten mit Wechsel der Sitzung und Wiederholung. |
| T15-01 | Aktuell gilt die allgemeine Trainerrolle ab Antrag und entfällt bei Ablehnung. Die Checkliste verlangt eine vorherige Genehmigung. Die parallele Arbeitsfassung setzt die vorherige Genehmigung um. Eine gemeinsame Abnahme beider Stände steht aus. |
| T33-21 | Die [73 Vergleiche](admin-lists-r45.md) haben nun konkrete App-Einstiege. Suche, Filter, Export und Detailaktion auf jeder mehrseitigen Liste sind noch nicht vollständig belegt. |
| T34-05, T34-10 | Weitere Kontowechsel ohne Verbindung, Medien- und Exportwege sowie externe Integrationen. |
| T35-01, T35-02, T35-04, T35-12, T35-15 | Eingaben, Sprachen, schmale Displays, Tastaturen und Abbruch je Formular. Kamera, Fotos, Dateien und Standort auf physischen Geräten einschließlich iOS. |
| T36-02, T36-11 | Durchgängige Bedienproben je Rolle und Ansicht sowie produktionsnahe Last. |

## Einführung

Der Gesamtpatch enthält die früheren Runden. Das Differenzpaket gilt für den unveränderten Stand von Runde 47. Den bereits aktualisierten Arbeitsbaum nicht nochmals patchen.

Den Server vor der App aktualisieren. Gemeinsamen Cache bereitstellen und die Push-Migrationen aus den Runden 36 und 40 vor der ersten Nutzung der neuen API abschließen. Bisher ungebundene Registrierungen werden erst nach dem nächsten angemeldeten Abgleich wieder genutzt. Bereits ausstehende ungebundene Sendungen werden übersprungen. Die Meldungen im Postfach bleiben erhalten. Bei der externen Anmeldung muss eine bereits verwendete E-Mail-Adresse ausdrücklich mit dem vorhandenen Konto verknüpft werden. Die [Hinweise zu bestehenden Integrationsschlüsseln](club-keys-r43.md) und die vereinbarte automatische Rolle `club_owner` gelten weiter. Kein iOS-Build und keine Veröffentlichung in dieser Runde.
