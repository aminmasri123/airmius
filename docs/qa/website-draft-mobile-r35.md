# T45-06 · Dateien im Website-Entwurf der App

**15.12.2026 · Runde 35 · Lokaler Stand in chat-upload-hotfix**

Die Abweichung aus [Modul 18](module-18.md) betraf den Zeitpunkt des ersten Speicherns. Die App bot Dateien nur im Nachrichtenfeld nach Einreichung an. Der bisherige Schutz vor normalen Entwurfsnachrichten bleibt erhalten. Der neue Weg verwendet die ausdrückliche Dateifreigabe `data.can_manage_draft_files` für einen bearbeitbaren, nicht zurückgezogenen Entwurf.

## Bedienung und Datenschutz

1. Im gespeicherten Vereinsentwurf unter „Dateien im Entwurf“ eine oder mehrere Dateien wählen. Die App zeigt bis zum bewussten Speichern die ausstehende Auswahl an. Bis zu fünf Dateien je Vorgang, bis zu 10 MB je Datei und insgesamt 100 MB je Projekt. Die Gesamtgrenze prüft das Backend.
2. „Dateien privat speichern“ sendet `files[]`, `draft_files=1` und `request_key` mit der aktuellen Sitzung. Es gibt kein Nachrichtenfeld im Entwurf. Die Wiederholung derselben Auswahl nach einem Fehler verwendet denselben Schlüssel. Nach einer unklaren Antwort lädt die App vor dem Entfernen oder Ergänzen der Auswahl zuerst den Serverstand. Erst wenn die Auswahl weiterhin lokal ist, kann sie mit einem neuen Schlüssel geändert werden. Eine schon gespeicherte Datei lässt sich nach einer Bestätigung mit ihrem Namen einzeln entfernen.
3. Solange eine Auswahl offen ist oder der Dateidialog bzw. Upload läuft, bleibt „Anfrage absenden“ gesperrt. Die Bestätigung erläutert, dass alle gespeicherten Dateien für die zuständige Verwaltung sichtbar werden und sich danach nicht mehr entfernen lassen. Die Dateien stehen anschließend zusammen mit Antworten im Projektverlauf.
4. Eine neue Sitzung, ein anderes Konto oder eine andere Projekt-ID erhält eine eigene Ansicht. Offene Dialoge der alten Ansicht werden geschlossen. Bei einem Rechtefehler blendet die App die bisherigen Projektdaten aus. Wechselt der Entwurf durch eine Einreichung in einer zweiten Ansicht in den Nachrichtenmodus, werden lokal ausgewählte private Dateien nicht als Nachricht übernommen.

## Nachprüfung bei verlorener Antwort und paralleler Bearbeitung

Vor der Nachbesserung konnte ein Upload bereits gespeichert sein, während die App nach einer verlorenen Antwort noch die lokale Auswahl anzeigte. Beim Entfernen ließ sich der Schlüssel verwerfen und anschließend die gespeicherte Datei versehentlich freigeben. Die ersten drei neuen Widgetfälle für teilweises Entfernen, Hinzufügen und einen fehlgeschlagenen Abgleich meldeten jeweils nur einen statt zwei Projektabrufen.

Die App vergleicht jetzt den eigenen `request_key` mit den gespeicherten Gruppen im bearbeitbaren Entwurf. Bei Bedarf prüft sie ältere Seiten. Erkennt sie den Upload, zeigt sie die vorhandenen Dateien an. Die lokale Auswahl wird nicht erneut hochgeladen. Die ursprüngliche Aktion löscht keine gespeicherte Datei. Scheitert der Abgleich, bleibt der Schlüssel erhalten und die Ansicht bietet einen erneuten Abruf an. Eine Einreichung ist bis zum erfolgreichen Abgleich gesperrt. Bei einem Konflikt während des Uploads wird sofort neu geladen.

Der Bestätigungsdialog nennt die geladenen Dateien und weist gegebenenfalls auf ältere Einträge hin. Die App übermittelt beim Absenden die zu diesem Stand gehörende `draft_files_revision`, wenn der Server sie geliefert hat. HTTP 409 mit `draft_files_changed` lädt den aktuellen Stand und verlangt eine erneute bewusste Bestätigung. Auch beim Nachladen von Seiten dürfen unterschiedliche Versionen nicht vermischt werden.

## Lokale Prüfungen

Windows, Flutter mit vorhandenem SDK und `--no-pub`, `TEST_TOKEN=qa35website`. Im Verzeichnis `mobile/airmius_mobile` wurden diese Befehle ausgeführt.

```text
flutter test --no-pub --concurrency=1 --reporter=expanded test/website_draft_api_test.dart test/website_project_test.dart test/website_project_upload_test.dart test/website_draft_files_test.dart
flutter analyze --no-pub lib/core/website_project_copy.dart lib/core/website_project_upload.dart lib/screens/website_project_screen.dart test/website_draft_files_test.dart test/website_draft_api_test.dart lib/core/airmius_api_client.dart
```

**23/23 mit der lokalen API bestanden.** Die Analyse der sechs Dateien war ohne Befund. In der Standardumgebung ohne den unten beschriebenen lokalen Testzugang wird der eine verbundene Fall nicht registriert.

- Die sechs zusätzlichen Widgetfälle betreffen die letzte und eine von zwei Dateien, das Ergänzen nach verlorener Antwort, einen fehlgeschlagenen Abruf mit anschließender Wiederholung, HTTP 409 beim Speichern und eine geänderte Revision beim Absenden. Beide Dateinamen erscheinen nach dem Abgleich im Bestätigungsdialog. Abbrechen löst weder Löschen noch Einreichen aus.
- Zwei Flutter-Clientinstanzen mit derselben synthetischen Vereinssitzung verwendeten nacheinander verschiedene Stände derselben Anfrage. Der ältere Stand wurde von Laravel mit 409 und `draft_files_changed` abgewiesen. Das Projekt war weiterhin ein privater Entwurf und fehlte im Admin-Katalog. Nach dem erneuten Abruf mit den beiden erwarteten Anhangs-IDs gelang die Einreichung mit der aktuellen Revision. Die eigene Uploadkennung war nur im bearbeitbaren Entwurf verfügbar. Die simulierte verlorene Antwort und der fehlgeschlagene Abgleich waren Widgetfälle. Der Versionskonflikt wurde zusätzlich über HTTP geprüft.

- Die Widget-Tests verwenden einen simulierten Dateidialog, einen synthetischen Kontotransport und echte Multipart-Kodierung. Sie prüfen zwei Anhänge, gesperrtes Absenden, einen fehlgeschlagenen Upload und dessen Wiederholung, Aktualisieren, Bestätigen und Abbrechen, fehlerhaftes und erfolgreiches Entfernen sowie den späteren Verlauf. Beim Wechsel zu einem nicht berechtigten Konto wurden ein offener Löschdialog und eine verspätete Upload-Antwort geprüft. Die Formulare liefen mit 130 % Schrift. Auf 390 × 844 wurden der deutsche Ablauf und die arabische Ansicht ohne Verwaltungsrecht geprüft. Auf 768 × 1024 und 1440 × 900 wurden die französischen bzw. englischen Dateiaktionen und das Abbrechen geprüft.
- Für den verbundenen Test wurde ein eigener Laravel-Spiegel mit PHP 8.4.27, isolierter SQLite-Datei, privatem lokalem Speicher und simulierter Mail unter `tmp/qa35website-app` eingerichtet. Der App-Client und die Upload- und Downloadfunktionen verwendeten echte HTTP-Aufrufe ausschließlich an `127.0.0.1:44936`. Das Testszenario legt einen neuen Vereinsentwurf an. Der Verein lädt eine erste Datei hoch. Ein fremdes Konto erhält beim Löschversuch 403. Nach Entfernen durch den Verein kann der alte Schlüssel die Datei nicht wiederherstellen (409).
- Die wiederholte Übertragung von zwei PNG-Dateien erzeugt genau zwei Anhänge. Das fremde Testkonto und die Verwaltung erhalten vor Einreichung beim Direktzugriff auf das Projekt und die signierten Links des Vereins 403. Der Admin-Katalog enthält den Entwurf nicht. Der Verein liest die beiden eigenen Downloads bytegenau.
- Nach Einreichung findet das Admin-Konto das Projekt im Katalog, liest dieselben Anhangs-IDs und beide Dateien bytegenau und antwortet. Das fremde Konto erhält weiterhin 403 auf Projekt und fremde Datei. Weitere Entwurfsuploads und das Entfernen durch den Verein erhalten 409. Der Verein liest am selben Projekt genau eine Antwort und beide Anhänge.

## Wiederholung des verbundenen Falls und Grenzen

Die lokale Testinstanz und ihr Startskript sind temporär. Für diesen Lauf startete `node tmp/qa35website-app/isolated.mjs serve` die isolierte Instanz. `seed-plans` lieferte über eine ausschließlich dort erweiterte Kopie von `tests/Fixtures/browser_qa_plans.php` frische synthetische Konten für `manager`, `reviewer` und `other`. Zum Wiederholen benötigt die lokale Kopie neben `teamToken` auch `adminToken` für den bestätigten Admin mit frischem `AdminTwoFactor::tokenAbility()` und `otherToken` für die fremde Person. Laufzeit zehn Minuten. Den JSON-Teil nach `BROWSER_QA_PLANS=` direkt im jeweiligen Testprozess als `QA_WEBSITE_DRAFT` übernehmen. Keine Zugangsdaten protokollieren. Die gemeinsame Seed-Datei blieb unverändert.

Der verbundene Lauf prüft den Flutter-Client gegen Laravel. Die Oberflächen wurden getrennt mit simulierten Schnittstellen geprüft. Kein physisches Gerät, kein nativer Dateidialog, keine echte Zustellung, keine externen Dienste. Dateien nahe der Speichergrenze und das Verhalten nach einem Betriebssystemabbruch während der Dateiauswahl sind in diesem App-Lauf offen.
