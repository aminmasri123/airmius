# Web und App · 15.12.2026 · Runde 43

**475 von 490 Fachfällen bestanden.** Zwei der zuvor 16 teilweise belegten Fälle sind abgeschlossen. [T02-12 und T17-01](club-keys-r43.md) betreffen die persönliche Schlüsselverwaltung und die erste Vereinsgründung. Die automatische Rolle `club_owner` bleibt nach der Produktentscheidung vom 15.12.2026 bestehen. Die frühere gegenteilige Anforderung im Prüfkatalog ist für die Abnahme abgelöst. Die allgemeine Ausgabe von Jetstream-Schlüsseln bleibt deaktiviert.

Die [Matrix](airmius-web-pruefmatrix.csv) führt 14 teilweise belegte Fälle und einen blockierten Fall. Die Ergebnisse sind über die Runden hinweg zusammengetragen. Jedes Modul hat eine Akte. Die erneute Gegenprüfung erfasste 61 Arbeitsbäume und alle 86 vorhandenen Modulberichte. Die folgenden Grenzen bleiben trotz der Teilergebnisse bestehen.

| Fall | Geprüft | Noch offen |
| --- | --- | --- |
| T06-05 | [Android-Systemfach](push-switch-r43.md) mit Hintergrund, Rückkehr und selektivem Abgleich | Native iOS-Ausführung und echte Zustellung einschließlich Kaltstart |
| T06-10 | Zwei Konten und verspätete Meldungen im Emulator | Betriebssystemzustand bis zur nächsten erfolgreichen Verbindung und echte Anbieter |
| T06-11 | Doppelte Meldung, Lesestatus und Fehler 503 | Anbieterwiederholungen auf getrennten realen Geräten |
| T15-01 | Allgemeine Trainerrolle gilt ab Antrag, Entzug bei Ablehnung | Entscheidung über den Zeitpunkt der Freischaltung, siehe [Prüfung der 16 Fälle](parallel-16-r41.md) |
| T33-21 | [Verkäuferberichte und Audit](admin-market-r43.md) bis Seite sechs sowie [Mailcenter](mail-retry-r43.md) | Übrige Verwaltungslisten und Aktionen einzeln vergleichen |
| T34-05 | Alte Hinweise und verspätete Schlüsselantworten beim Kontowechsel | Weitere zwischengespeicherte Bereiche unter Gerätewechsel, iOS |
| T34-10 | Einmalige Schlüsselanzeige, eingeschränkte Maildiagnosen, reduzierte Auditantworten | Übrige Protokoll- und Exportwege, externe Anbieter |
| T35-01 | Kennwort, Berechtigung und Bezeichnung bei Schlüsseln, SMTP-Kennwort | Vollständiger Vergleich der Pflicht- und Längengrenzen aller Formulare |
| T35-02 | Unicode, Kennwortleerzeichen, vier Sprachen bei Schlüsseln | Zeichen- und Sprachfälle in weiteren Modulen |
| T35-04 | 320, 768 und 1.440 Pixel in Edge, schmale und querformatige Flutter-Ansichten | Übrige Bildschirmgrößen und Bedienwege |
| T35-12 | [Abbruchdialog bei Empfehlungen](recommendations-app-r43.md), keine automatische zweite Schlüsselausgabe | Weitere Formulare mit Entwürfen und Navigation |
| T35-15 | [Standort und manuelle Eingabe](location-device-r41.md) im Emulator | Kamera, Dateien, Medien und Standort auf getrennten Geräten einschließlich iOS |
| T36-02 | [1.047 Dateien](ui-coverage-followup.md) klassifiziert, 140 aktive Inertia-Seiten über tatsächlich gelieferte Antworten belegt | Rollen und Interaktionen aller Flächen, 67 Flutter-Dateien noch ohne belegten Einstieg |
| T36-11 | Lokale Antwortgrößen und Seitenwechsel für Berichte und Audit | Last- und Zielwerte über alle Bereiche und reale Netze |
| T01-14 · blockiert | [Simulierter Anbieter](social-login-r42.md) mit Kontotrennung für Web und App | Separate Testzugänge und Rückleitungen für echte Anbieter wie Google und Microsoft |

## Einführung

Der Stand ist lokal. Keinen Patch zusätzlich zum identischen Arbeitsbaum einspielen. Der Gesamtpatch enthält alle bisherigen Runden. Das Differenzpaket gilt ausschließlich für den unveränderten Stand von Runde 42.

Zuerst den Server mit den mitgelieferten Migrationen aktualisieren, anschließend kompatible App-Versionen bereitstellen. Die Push-Migrationen aus den Runden 36 und 40 müssen vor der ersten Nutzung der neuen API abgeschlossen sein. Bestehende ungebundene Registrierungen werden erst nach dem nächsten angemeldeten Abgleich wieder genutzt. Bereits ausstehende ungebundene Sendungen werden übersprungen. Die Meldungen im Postfach bleiben erhalten. Bei der externen Anmeldung muss eine bereits verwendete E-Mail-Adresse ausdrücklich mit dem vorhandenen Konto verknüpft werden. Die [Hinweise zu bestehenden Integrationsschlüsseln](club-keys-r43.md) sind vor der Einführung zu beachten.
