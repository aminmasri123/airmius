# Web und App · 15.12.2026 · Runde 44

**475 von 490 Fachfällen bestanden.** Die [Abnahmematrix](airmius-web-pruefmatrix.csv) enthält 14 Teilnachweise und einen blockierten externen Login. Die 490 Einträge sind der kumulierte Stand aus den Prüfrunden. 22 Nachweise sind in dieser Runde aktualisiert. Die [16 ursprünglichen Fachfälle](parallel-16-r41.md) wurden parallel bearbeitet. [Vereinsschlüssel und Erstanlage](club-keys-r43.md) sind daraus abgeschlossen. Das Gründerkonto behält automatisch `club_owner`.

Im erneuten Vergleich waren alle 61 Arbeitsbäume lesbar. Die 86 Modulberichte sind in den 19 zentralen Modulakten samt Ergänzungen berücksichtigt. Der [frühere Befund zu Jetstream](ergaenzungen/module-19.md) bleibt als historische Notiz erhalten. Die persönliche Verwaltung auf Vereinsebene läuft getrennt davon.

## Was gleichzeitig lief

| Prüfweg | Ergebnis der abschließenden Läufe |
| --- | --- |
| Laravel und PHP | 4.509 bestanden, vier übersprungen, 118.196 Zusicherungen in sechs getrennten Prozessen. Die drei generischen Jetstream-Schlüsseltests und der Test für ausgeschaltete Registrierung passen nicht zur Testkonfiguration. Zwei Startwarnungen für veraltete PHP-Sitzungseinstellungen. |
| Flutter | 1.422 Tests bestanden. Flutter-Analyse ohne Befund. |
| Web | 287 Tests bestanden. Vite-Build im Modus browser-qa erfolgreich. |
| Browser | Neun Fälle zu Gründung, Schlüsseln und Berichten, drei zu simulierter Anmeldung, vier zum Angebotsimport. Dazu zwölf [Dateifreigaben](shared-files-r44.md), vier [Zuordnungen](admin-assignments-r44.md) und eine Checkout-Komponentenprüfung mit drei Breiten. |
| Mobilgerät | [Android 16 im Emulator](media-device-r44.md) mit Belegkamera, Berechtigungswechsel, Dokumentauswahl und Chat. |
| Abdeckung | [1.605 von 2.395 Kombinationen](route-coverage-followup.md) aus HTTP-Methode und Pfad tatsächlich beobachtet. 140 aktive Inertia-Seiten erkannt. [67 Dateien ohne Einstieg](ui-coverage-followup.md) einzeln einer Prüfaufgabe zugeordnet. |

Das sind die vollständigen lokalen Standardläufe für PHPUnit, Flutter und die Frontend-Tests sowie gezielte Browser-, Brücken- und Gerätetests. Die Browserläufe verwenden lokale Testserver oder einen isolierten Komponentenaufbau. Es wurden weder alle 490 Abläufe in jeder Rolle neu durchgeklickt noch echte Anbieter oder Zahlungen verwendet.

Der erste parallele Lauf zeigte einen unvollständigen Flutter-Import während der Integration und eine dauerhaft laufende Chat-Animation beim Auswählen eines Anhangs. Beides korrigiert, anschließend gesamter App-Lauf erfolgreich. Das Inventar wurde nach den Änderungen neu erstellt. Ein Browserlauf zur simulierten Anmeldung überschritt die Navigationsfrist. Die Wiederholung bestand bei gleicher Frist auf allen drei Größen. Der Berichtstest wartete zuvor auf die Zeichenfolge 101. Auch der ungefilterte Wert 1010 erfüllte diese Bedingung. Die Prüfung wartet jetzt auf den exakten Gesamtwert und die passende Seitenzahl.

## Kasse im Web und in der App

Im Flutter-Test mit 360 × 640 Pixeln reichte eine Straße aus Leerzeichen zum Absenden, wenn das Feld durch Scrollen nicht mehr registriert war. Die Kasse hält nun alle Felder im Formular. Der Test verlangt vor der Korrektur der Adresse null Bestellanfragen. Bei der Auswahl ohne angebotene Zahlungsart bleibt der Abschluss gesperrt. Zurück und Schließen erlauben das Weiterbearbeiten oder bewusste Verwerfen. Eine laufende Bestellung lässt sich nicht durch erneutes Tippen duplizieren. Eine neue Preisberechnung nach geänderter Summe verlangt die erneute Bestätigung. Nach einem unklaren Serverfehler bleibt die Wiederholungskennung erhalten.

Im Web sperrt der Checkout während einer Anfrage Eingaben, Mengenänderungen und Entfernen. Die bisherige Entwurfsabfrage greift bei unterstützten Inertia-Wechseln und beim Verlassen der Seite. Das lokale Komponentenexperiment in Edge verwendet synthetische Antworten bei 360, 768 und 1.440 Pixeln. Eine echte Zahlungsbestätigung durch einen Anbieter gehört nicht zu diesem Lauf.

Gezielt wiederholbar mit `node --test tests/Browser/commerce-quote-review.cjs` und in `mobile/airmius_mobile` mit `flutter test --no-pub test/commerce_quote_review_test.dart test/guest_marketplace_test.dart`. Für Edge unter Windows wurde `PLAYWRIGHT_CHANNEL=msedge` verwendet.

## Verbleibende Nachweise

| Fall | Geprüft | Noch offen |
| --- | --- | --- |
| T06-05 | [Android-Systemfach](push-switch-r43.md) mit Hintergrund, Rückkehr und selektivem Abgleich | Native iOS-Ausführung und echte Zustellung einschließlich Kaltstart |
| T06-10 | Zwei Konten und verspätete Meldungen im Emulator | Betriebssystemzustand bis zur nächsten erfolgreichen Verbindung und echte Anbieter |
| T06-11 | Doppelte Meldung, Lesestatus und Fehler 503 | Anbieterwiederholungen auf getrennten realen Geräten |
| T15-01 | Allgemeine Trainerrolle gilt ab Antrag, Entzug bei Ablehnung | Entscheidung über den Zeitpunkt der Freischaltung, siehe [Prüfung der 16 Fälle](parallel-16-r41.md) |
| T33-21 | [Zahlungen und Verträge](admin-assignments-r44.md) bis Seite elf, Berichte und Audit bis Seite sechs | Weitere Listen und Exporte pro Rolle |
| T34-05 | Wechsel während der Dateivorschau und Freigabe, Rechteentzug nach Zahlungszuordnung | Weitere Arbeitsspeicher und Gerätewechsel |
| T34-10 | [Freigabelinks](shared-files-r44.md) nach Kontosperre, Rechteverlust, Ablauf und Widerruf sowie persönliche Schlüssel | Übrige Export- und Protokollwege, externe Anbieter |
| T35-01 | Adresspflichtfelder auch nach Scrollen, Importkorrektur | Weitere Formulare und Grenzlängen |
| T35-02 | Zahlungsnotiz mit Emoji und Umlaute im Entwurf | Weitere Sprach- und Exportfälle |
| T35-04 | Kasse, Verträge und zugeordnete Zahlung auf kleinen Displays, Querformat im Web | Weitere Formulare und reale Geräte |
| T35-12 | Kasse, Dateifreigabe, Anhänge und Belegabbruch | Weitere Entwürfe und Navigationswege |
| T35-15 | [Android-Kamera und Dokumentwähler](media-device-r44.md), [Standort](location-device-r41.md) im Emulator | Physische Geräte, nativer Speicherdialog und iOS |
| T36-02 | 1.047 Dateien inventarisiert und [67 Einträge nachverfolgt](flutter-screen-review.csv) | Tatsächlicher Bedienweg, Persistenz und Rollen aller Interaktionen |
| T36-11 | Seite elf mit realen lokalen Datenbankantworten sowie Berichte und Import | Produktionsnahe Last und reale Netzbedingungen |
| T01-14 · blockiert | [Simulierter Anbieter](social-login-r42.md) mit Kontotrennung für Web und App | Separate Testzugänge und Rückleitungen für echte Anbieter wie Google und Microsoft |

## Einführung

Der Stand ist lokal. Keinen Patch zusätzlich zum identischen Arbeitsbaum einspielen. Der Gesamtpatch enthält alle bisherigen Runden. Das Differenzpaket gilt ausschließlich für den unveränderten Stand von Runde 43.

Zuerst den Server mit den mitgelieferten Migrationen aktualisieren, anschließend kompatible App-Versionen bereitstellen. Die Push-Migrationen aus den Runden 36 und 40 müssen vor der ersten Nutzung der neuen API abgeschlossen sein. Bestehende ungebundene Registrierungen werden erst nach dem nächsten angemeldeten Abgleich wieder genutzt. Bereits ausstehende ungebundene Sendungen werden übersprungen. Die Meldungen im Postfach bleiben erhalten. Bei der externen Anmeldung muss eine bereits verwendete E-Mail-Adresse ausdrücklich mit dem vorhandenen Konto verknüpft werden. Die [Hinweise zu bestehenden Integrationsschlüsseln](club-keys-r43.md) sind vor der Einführung zu beachten.

Für den App-Download muss die neue Dateiroute bereits vorhanden sein. Bereits heruntergeladene Kopien bleiben beim Empfänger. Eine explizit widerrufene Freigabe bleibt ungültig. Eine nur durch fehlende Rechte gesperrte Freigabe kann bei wiedererteilten Rechten bis zu ihrem Ablauf erneut nutzbar werden.
