# Web und App · 15.12.2026 · Runde 49

**477 von 490 Webfällen bestanden.** Zwölf Fälle sind teilweise belegt. Bei T01-14 fehlt eine echte Anmeldung beim externen Dienst. Die [Prüfmatrix](airmius-web-pruefmatrix.csv) erfasst den letzten dokumentierten Stand pro Fachfall aus 48 Kapiteln. Die automatisierten Tests laufen gemeinsam. Die manuellen Abnahmen und Gerätetests stammen aus unterschiedlichen Durchläufen. Die 19 Modulberichte und ihre Zuordnung zu den Arbeitsbäumen sind in [Runde 48](runde-48.md) beschrieben.

## Was sich für Nutzer geändert hat

| Bereich | Ergebnis und Gegenprobe |
| --- | --- |
| [Trainerfreigabe und Arbeitsbereich](freigabe-und-wechsel.md) | T15-01 und T34-05 sind jetzt bestanden. Ein Trainerantrag aktiviert die allgemeine Rolle erst nach Genehmigung. Unabhängige Rechte bleiben erhalten. Nach dem Wechsel in einen anderen Verein oder ein anderes Konto bleiben zuvor angezeigte private Inhalte getrennt. |
| [Auskunft und Löschen](../../tests/Feature/PrivacyRecordOwnershipTest.php) | Ein Datensatz mit Kontozuordnung gehört diesem Konto. Bei einem Gastdatensatz ohne Kontozuordnung kommt nur eine bestätigte E-Mail-Adresse als Nachweis infrage. Beide Auskunftswege und das Löschen wurden mit gleicher Kontaktadresse geprüft. Fremde Projekte und Bewerbungen bleiben erhalten. Benachrichtigungen im Export enthalten nur ausgewählte Textfelder. Die Einladung bleibt im eigentlichen Postfach nutzbar. |
| [Zahlungen](../../tests/Feature/PaymentDiagnosticsTest.php) | Bei der Rückkehr vom Zahlungsdienst zählt die zum Auftrag gespeicherte Referenz. Eine fremde Bestätigung aktiviert kein Abo. Eine wiederholte Bestätigung löst keine zweite Aktivierung aus. Bei verzögerter Rückmeldung bleibt der Vorgang offen. Der Hinweis ist in vier Sprachen vorhanden. Diagnosen der geprüften Zahlungswege enthalten keine rohen Transportfehler. Ein Erstattungsversuch kann wiederholt werden. |
| [Abos und Rechnungen](admin-subscriptions-r49.md) | In fünf Listen wurden unter anderem der 51. Treffer, die letzte Seite nach Bestätigung, die gezielte Bearbeitung älterer Verträge und der Zugriff auf Belege geprüft. Ein zweiter Admin kann dieselbe Überweisung nicht erneut bestätigen. |
| [Sponsoring](admin-sponsors-r49.md) | In drei Listen mit je 101 Datensätzen wurden Seitenwechsel, Rückkehr und Auswahl nach Vereinsnummer geprüft. Das unterscheidet gleichnamige Vereine auch in Flutter. |
| [Mailcenter](admin-mail-r49.md) | Die drei Verläufe für Aufträge, Fehler und Prüfprotokoll können einzeln durchgeblättert werden. Der Server beschränkt das Prüfprotokoll einschließlich Bearbeiter-ID auf Superadmins. |

## Nachweis im gemeinsamen Arbeitsbaum

Lokaler Stand `chat-upload-hotfix` auf Basis von `c7b9165e1`. Windows, PHP 8.4, SQLite im Arbeitsspeicher, synthetische Konten und Testantworten für externe Dienste. [Der gemeinsame Teststarter](../../scripts/qa-local.php) wurde mit `php scripts/qa-local.php` und dem lokalen Flutter-SDK ausgeführt. Er startet Webtests, Web-Build, App-Analyse, Flutter-Tests und die sechs getrennten Laravel-Prozesse parallel. Bei der abweichenden Authentifizierungskonfiguration prüft er zusätzlich, ob genau die vorher übersprungenen Tests bestehen.

| Prüfung | Ergebnis |
| --- | --- |
| Laravel | 4.592 regulär bestanden, 122.518 Zusicherungen. Vier bedingte Tests separat mit neun Zusicherungen bestanden. Insgesamt 4.596. |
| Web | 295 von 295 bestanden. Web-Build erfolgreich. |
| Flutter | 1.487 Tests bestanden. Analyse ohne Befund. |
| Gesamt | 6.378 Tests in 359,6 Sekunden. Die Dauer betrifft den letzten gemeinsamen Lauf. |

Der erste Lauf meldete zwei fehlende Filterwerte im Testaufbau des Mailcenters. Nach Ergänzung der Werte und einer Prüfung langer Suchtexte mit Emojis bestanden die Webtests und die gemeinsame Wiederholung. Vier Gegenproben zur Datentrennung und fünf zu Zahlungsabläufen waren vor den Korrekturen fehlgeschlagen. Die abschließende gezielte Auswahl der beiden Testklassen bestand mit 14 Tests und 105 Zusicherungen. Die lokale PHP-Konfiguration meldet beim Start zwei veraltete Einstellungen für Sitzungskennungen. Protokolle des Abschlusslaufs liegen lokal in `tmp/local-qa-9ecb4de44d7c` und `tmp/phpunit-98470305437f`. Die geprüften Daten stammen aus dieser Testumgebung.

Die ergänzenden Prüfungen der elf [Verwaltungslisten](admin-lists-r45.md) sind in den Zahlen oben nicht nochmals addiert. Je drei verbundene Edge-Läufe für Abos, Sponsoring und Mailcenter bestanden. Die berechtigte Protokollansicht wurde gesondert in PHP, Flutter und dreimal in Edge mit simulierter Übertragung geprüft. Der verbundene Mailcenter-Lauf belegt den Zugriff ohne Protokollrecht. Ein Flutter-Lauf für Abos und zwei für Sponsoring liefen zusätzlich gegen lokales Laravel.

Die [Routenmessung](route-coverage-followup.md) erfasst 25.622 zugeordnete Anfragen und 1.638 von 2.408 Methodenkombinationen. [Das Oberflächeninventar](ui-coverage-followup.md) zählt 601 Vue- und 458 Flutter-Dateien. Die 140 aktiven Webansichten wurden vom Server zurückgegeben, darunter vier erwartete Fehlerseiten. Daraus allein folgt keine vollständige Bedienprüfung.

Nach dem Aktualisieren der Inventare bestanden erneut alle 295 Webtests. Die lokale Prüfübersicht enthält die Statuswerte aller 490 Fälle. Edge öffnete die Übersicht mit 1.440, 768, 390 und 320 Pixeln. Die Filter, Aufruf mit der Tastatur, Schließen per Escape und alle 35 lokalen Ziele wurden geprüft.

Der zusätzliche Android-Build über `flutter build apk --debug --no-pub --target-platform android-x64` mit lokaler Testadresse 127.0.0.1 auf Port 45249 und `AIRMIUS_USE_HTTP=true` gelang. Das Paket ist für den Emulator vorgesehen. Flutter meldete einen künftigen Umstellungsbedarf für `file_picker`, `mobile_scanner` und `package_info_plus` wegen der Verwendung des Kotlin-Gradle-Plugins. Protokoll `tmp/qa49apk.log`. Die früheren Browserprofile und das fremde Messskript für KI-Trainingspläne wurden aus den beiden Änderungspaketen herausgehalten. Der normale Git-Index bleibt unverändert.

## Restliche 13 Fachfälle

| Fälle | Fehlender Nachweis |
| --- | --- |
| T01-14 · blockiert | Anmeldung und Abbruch bei einem eingerichteten echten externen Anbieter. |
| T06-05, T06-10, T06-11 | Push-Zustellung über FCM und APNs auf zwei Geräten bei Sitzungswechsel, Neustart und Wiederholung. |
| T33-21 | Detailaktionen der 73 Listen, insbesondere native Bearbeitung aller Tarifdetails einschließlich Länderpreisen und Exporte. |
| T34-10 | Weitere Medien-, Export- und externe Integrationswege. Frühere Protokolle wurden nicht nachträglich geändert. |
| T35-01, T35-02, T35-04, T35-12, T35-15 | Eingaben, Sprachen, schmale Displays, Tastaturen und Abbruch je Formular. Kamera, Fotos, Dateien und Standort auf physischen Geräten einschließlich iOS. |
| T36-02, T36-11 | Durchgängige Bedienproben je Rolle und Ansicht sowie produktionsnahe Last in einer separaten Testumgebung. |

## Vor einer Einführung

Der Gesamtpatch gilt für den Basisstand `c7b9165e1`. Der Differenzpatch gilt für das unveränderte Gesamtpaket aus [Runde 48](runde-48.md). Beide enthalten die inzwischen gemeinsam geprüfte Trainerfreigabe. Bereits aktualisierte Arbeitsbäume brauchen keinen erneuten Patch.

Zuerst den Server und den gemeinsamen Cache bereitstellen. Vor der ersten Nutzung der neuen API die Push-Migrationen aus den Runden 36 und 40 abschließen. Bisher ungebundene Registrierungen werden nach dem nächsten angemeldeten Abgleich wieder genutzt. Bereits ausstehende ungebundene Sendungen werden übersprungen. Das Postfach bleibt erhalten. Bei älteren offenen Traineranträgen mit `role_activated=true` zuerst die bestehenden Rechte je Konto abgleichen. Bereits erteilte Rechte werden nicht automatisch entzogen. Die automatische Rolle `club_owner` und die [Regel für persönliche Vereinsschlüssel](club-keys-r43.md) bleiben erhalten. Keine echten Zahlungen, Zustellungen oder Produktionsänderungen. Kein iOS-Build.
