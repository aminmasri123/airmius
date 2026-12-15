# Web und App · 15.12.2026 · Runde 46

**475 von 490 Fachfällen bestanden.** 14 Fälle sind teilweise belegt. Bei T01-14 fehlt eine echte Anmeldung beim externen Dienst. Diese Runde aktualisiert 13 Einträge in der [Prüfmatrix](airmius-web-pruefmatrix.csv). Von 61 Arbeitsbäumen waren alle lesbar. Die 86 Modulberichte aus den anderen Arbeitsbäumen sind in den 19 Modulberichten und deren Ergänzungen berücksichtigt. Das prüft den Inhalt der Berichte, nicht jede lokale Datei auf eine mögliche Zusammenführung.

## Was sich für Benutzer ändert

Mit dem Recht `subscriptions.manage` in der App die Handelsverwaltung öffnen und **Berichte und Verwaltung** aufklappen. Die App lädt die jeweilige Ansicht beim Öffnen. Fünf Menüpunkte führen zu den sechs in [Runde 45](runde-45.md) fehlenden Verwaltungswegen. Bei einem älteren Server ohne Freigabemerkmal bleibt dieses Menü verborgen.

| Menüpunkt | Prüfung und Ergebnis |
| --- | --- |
| Lager | [Suche](commerce-locations-r46.md) nach Name, Stadt und Land einschließlich später Seiten. |
| Anbieterprofil und Standorte | Persönliche und vereinsbezogene Daten getrennt. Dies gilt auch für öffentliche Anbieter- und Produktseiten, die mobile Produktkarte und die Verkäuferprüfung. Bei fehlender Zuordnung wird kein beliebiges Profil ausgewählt. |
| OSS · Länder und Währungen | Web und App zeigen abgeschlossene Bestellungen mit Steuerland je Währung. Aus zwei Euro-Bestellungen und einer Dollar-Bestellung über jeweils 11,96 ergeben sich 23,92 EUR und 11,96 USD. Eine offene Bestellung zählt nicht. Netto, Steuer und Brutto bleiben getrennt. |
| Werbestatistik | [Kampagnen und Diagnose](ad-report-r46.md) verwenden dieselbe Auswahl und die seit Tagesbeginn verstrichene Zeit. Beim Test mit 101 Kampagnen genügten zwei Abfragen der Ereignisse pro Seite. |
| Vereinskonten und Auszahlungen | [Kontoprüfungen und Verkaufspositionen](club-payouts-r46.md) bleiben getrennt. Die App übernimmt die Vier-Augen-Prüfung. Sie reiht diese Schreibaktionen nach Verbindungsfehlern nicht zum erneuten Versand ein. Keine reale Überweisung. |

In Web und API fasst die Datenbank 1.000 Testbestellungen in einer Abfrage nach Land und Währung zusammen. Die neue OSS-Ansicht verwirft angezeigte Beträge bei fehlgeschlagenem Neuladen und erlaubt einen neuen Versuch. Die App verbirgt die zusätzlichen Berichte ohne Freigabe. Der Server kontrolliert das Recht bei den einzelnen Aufrufen. Ein Konto mit ausschließlich `marketplace.manage` erhält auf die vier neuen Lesewege HTTP 403. Bei einem Wechsel der angemeldeten Sitzung wird die bisherige Ansicht gesperrt.

## Durchläufe und Abgrenzung

Lokale Testdaten unter Windows. Weder eine Bereinigung bestehender Kundenprofile noch ein Versand, eine Bankbuchung oder ein Deployment gehörten zu diesem Lauf. Die Laravel-Suite prüft HTTP-Antworten. Die Widgets und der Browser prüfen zusätzlich ausgewählte Bedienwege.

| Prüfung | Ergebnis |
| --- | --- |
| PHP mit sechs Prozessen und getrenntem SQLite | 4.540 Tests bestanden, vier übersprungen, 118.995 Zusicherungen in 268,7 Sekunden. Drei Tests betreffen die deaktivierte allgemeine Jetstream-API, einer die nur bei geschlossener Registrierung geltende Regel. PHP meldete zwei veraltete Sitzungseinstellungen. |
| Flutter | 1.458 Tests bestanden in 168 Sekunden. Statische Analyse ohne Befund. |
| Web | 294 Node-Tests bestanden. Vite-Build im Modus browser-qa erfolgreich. |
| Edge | Drei erfolgreiche Anmeldungen im isolierten Testsystem mit Kontrolle der OSS-Beträge bei 320 × 640, 720 × 360 und 1.440 × 900. Zusätzlich drei getrennte Komponentenprüfungen für Vereinsauszahlungen. |
| Flutter mit Laravel | Mit demselben lokalen Datenbestand und der Berechtigung für die Handelsverwaltung alle fünf Menüpunkte bei 320 × 640 geöffnet. Beide Vereinslisten geöffnet. Euro- und Dollarwerte überprüft und jeweils über Zurück ins Menü gewechselt. Ein echter HTTP-Transport verbindet das Flutter-Testprogramm mit dem lokalen Laravel-Server. Das ist kein Lauf auf einem physischen Telefon. |
| Android | Debug-APK für x64 mit lokaler Testadresse gebaut. Gradle benötigte 282,7 Sekunden. Warnungen zur künftigen Kotlin-Unterstützung der Plug-ins und zu unterschiedlichen SDK-XML-Versionen. Kein Release-Build. |

### Lokale Wiederholung

1. Einen separaten leeren QA-Pfad verwenden. In der Projektwurzel `node node_modules/vite/bin/vite.js build --mode browser-qa --outDir tmp/browser-qa-commerce-reports/public/browser-qa-build` und einmal `node scripts/browser-qa.mjs --commerce-reports setup` für die isolierte SQLite-Datenbank ausführen. Die Fixture ist ausschließlich für lokale Testdaten vorgesehen.
2. `node node_modules/@playwright/test/cli.js test -c tests/Fixtures/commerce-reports.config.cjs` startet Edge samt eigenem Server. Der Test lässt nur Verbindungen zum Testserver zu.
3. Für den verbundenen Flutter-Test separat `node scripts/browser-qa.mjs --commerce-reports serve` starten. `QA_BRIDGE_URL` auf `http://127.0.0.1:45246` und `QA_BRIDGE_DIR` auf das absolute Verzeichnis `tmp/browser-qa-commerce-reports` setzen. Das JSON nach `QA_MARKET_REPORTS=` aus `node scripts/browser-qa.mjs --commerce-reports seed-market-reports` an `QA_REPORT_SAMPLE` übergeben. Im App-Verzeichnis `flutter test --no-pub test_qa/commerce_reports_bridge_test.dart` ausführen und den Server danach stoppen. Zugangsdaten bleiben lokal.
4. [Routenbeobachtung](route-coverage-followup.md) und [Oberflächeninventar](ui-coverage-followup.md) zählen 1.617 beobachtete von 2.405 Methodenkombinationen und 1.055 Oberflächendateien. Die Zahl der beobachteten Methoden umfasst auch Weiterleitungen und Ablehnungen.

## Was zur vollständigen Abnahme fehlt

| Fälle | Fehlender Beleg |
| --- | --- |
| T01-14 | Anmeldung und Abbruch bei einem eingerichteten echten externen Anbieter. |
| T06-05, T06-10, T06-11 | Push-Zustellung über FCM und APNs auf zwei Geräten mit Wechsel der Sitzung und Wiederholung. |
| T15-01 | Aktuell gilt die allgemeine Trainerrolle ab Antrag und entfällt bei Ablehnung. Die Checkliste verlangt eine vorherige Genehmigung. Diese Produktentscheidung steht aus. |
| T33-21 | Die [73 Vergleiche](admin-lists-r45.md) haben nun konkrete App-Einstiege. Suche, Filter, Export und Detailaktion auf jeder mehrseitigen Liste sind noch nicht vollständig belegt. |
| T34-05, T34-10 | Weitere Kontowechsel ohne Verbindung, Medien- und Exportwege sowie externe Integrationen. |
| T35-01, T35-02, T35-04, T35-12, T35-15 | Eingaben, Sprachen, schmale Displays, Tastaturen und Abbruch je Formular. Kamera, Fotos, Dateien und Standort auf physischen Geräten einschließlich iOS. |
| T36-02, T36-11 | Durchgängige Bedienproben je Rolle und Ansicht sowie produktionsnahe Last. |

## Einführung

Der Gesamtpatch enthält die früheren Runden. Das Differenzpaket gilt für den unveränderten Stand von Runde 45. Den bereits aktualisierten Arbeitsbaum nicht nochmals patchen.

Den Server vor der App aktualisieren. Gemeinsamen Cache bereitstellen und die Push-Migrationen aus den Runden 36 und 40 vor der ersten Nutzung der neuen API abschließen. Bisher ungebundene Registrierungen werden erst nach dem nächsten angemeldeten Abgleich wieder genutzt. Bereits ausstehende ungebundene Sendungen werden übersprungen. Die Meldungen im Postfach bleiben erhalten. Bei der externen Anmeldung muss eine bereits verwendete E-Mail-Adresse ausdrücklich mit dem vorhandenen Konto verknüpft werden. Die [Hinweise zu bestehenden Integrationsschlüsseln](club-keys-r43.md) und die vereinbarte automatische Rolle `club_owner` gelten weiter. Kein iOS-Build und keine Veröffentlichung in dieser Runde.
