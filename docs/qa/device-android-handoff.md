# Android-Geräteprüfung am 15.12.2026

## 15.12.2026 · Runde 31 · Direktnachrichten zwischen Web und Android

Ein Sportler in Edge und ein Trainer auf dem eigenständigen virtuellen Android-16-Gerät nutzten verschiedene Anmeldungen am selben isolierten Laravel-Server auf dem Rechner. Der Flutter-Client lief als installierte QA-App. Flugmodus mit lokalem Zugang per ADB. Die Browserprüfung blockierte WebSockets und fremde Ziele.

Der erste Webtext kam mit roter 1 am Gerätestart und in der Zeile an. Vor Öffnen fehlte die Lesezeit in SQLite. Danach waren Zustellung und Lesezeit für den richtigen Empfänger gesetzt. Der Trainer antwortete. Edge zeigte nach Aufruf und Neuladen die Antwort und „Gelesen von 1/1“. Der Chat hatte in der App zunächst immer zwei Häkchen und in der eigenen Übersicht kein Zahlensymbol in der Kopfzeile.

Bei 160 Prozent Schrift und 800 × 360 logischen Pixeln meldete die App mit offener Tastatur einen Überlauf um 226 Pixel. Die korrigierte QA-App behielt Eingabefokus und Text bei der Drehung ins Hochformat und zurück. Die im Querformat abgesendete Nachricht erschien einmal in Edge. Auf die nächste Webnachricht stieg die Zahl in der offenen Liste an. Nach dem Update waren die Zähler auf der Startseite, in der Chatübersicht oben und neben dem Kontakt sichtbar. Nach dem Öffnen und der Rückkehr zur Liste waren beide dort verschwunden. Vier Nachrichten, vier zugehörige Empfangszeilen und vier Lesezeitpunkte. Eine weitere Eingabe diente nur der Layoutkontrolle und wurde nie gesendet.

T05-01 ist für das virtuelle Zweitgerät und den Web-PC belegt. Ein physisches Telefon, Push über externe Anbieter und Mobilfunk wurden nicht geprüft. Nach Abschluss wurden Schriftgröße und automatische Drehung wiederhergestellt, der Testemulator und die beiden lokalen Hilfsdienste beendet.

## 15.12.2026 · Runde 30 · Systemdesign, große Schrift und Kalender

Im getrennten Android-16-Emulator mit 360 × 800 logischen Pixeln, 160 Prozent Systemschrift und lokalem SQLite wurde das neu gebaute QA-Paket mit dem bestehenden Testschlüssel aktualisiert. Die ersten Installationsversuche mit älterer Version beziehungsweise anderem Schlüssel zählen nicht als Nachweis. Die Android-Systemoberfläche reagierte beim Start einmal verzögert und lief nach Warten weiter.

Nach Wechsel auf Englisch und automatisches Design folgte die App dem dunklen Android-Design und behielt die Auswahl nach erzwungenem Prozessende, erneutem Öffnen und der Aktualisierung. Anschließend wieder hell. „My invoices“ zeigte 41,62 EUR für Süd und 73,46 EUR für Nord in englischer Formatierung. Auf Arabisch erschienen Betrag und Status übersetzt. Im Aufgabendialog auf Januar und zurück, den 16. Dezember gewählt und gespeichert. Auf dem Kalender waren arabische Ziffern sichtbar, im Datumsfeld 16.12.2026. SQLite bestätigte den 16. Dezember 2026.

Auf Deutsch waren beide langen Vereinsnamen unterscheidbar. Die Karte zeigte nach dem Wechsel Nord und „Aktiv“. Hinterlegte Testaufgaben blieben nach System-Zurück und „Verwerfen“ erhalten, die neue Aufgabe Discard30 fehlte wie erwartet. Eine vorherige abweichende Testeingabe hatte nach Schließen der Tastatur den Speichern-Knopf getroffen und wurde separat identifiziert. Nach der Abmeldung ist Outlook bei großer Schrift lesbar. Keine externe Anmeldung ausgeführt.

## Runde 29 · Standort, Wiederaufnahme und Kurswechsel

Android 16, 720 × 1600 bei 320 dpi, 360 × 800 logische Pixel, installierte QA-App und getrennte lokale Laravel-Instanz mit synthetischem Sportlerkonto. Beim erneuten Start war die Schrift bei 160 %. Das war die Testgröße für die folgenden Wege. Vor dem Beenden erneut auf 100 % gesetzt und den Wert 1.0 sowie eingeschalteten Standort per Systemabfrage bestätigt. Die frühere Rückstellung hatte beim nächsten Start nicht vorgelegen.

- Standort zunächst verweigert und nach „GPS erneut prüfen“ erlaubt. Während der Bildschirm nachweislich schlief, kamen weitere simulierte Positionen an. Nach einer längeren Lücke zählte der Sprung von rund 3,3 km nicht zum Lauf. Abschalten des Standorts pausierte die Aufzeichnung. Nach erneutem Einschalten und Prüfen konnte der Sportler sie bewusst fortsetzen.
- Zwei Verbindungsabbrüche durch zeitweises Entfernen der lokalen Portweiterleitung. Offline pausiert, Warnung kontrolliert, App beendet, nach Wiederherstellung mit demselben Konto erneut gestartet. Zunächst 10 bestätigte Punkte und 39 m, nach Nachsenden 14 und 83 m. Der erste Nachweis zeigte einen weiter aktiven Serverstatus trotz lokaler Pause. Nach Korrektur folgte der zweite Versuch von 15 Punkten und 83 m auf 19 und 128 m. Der Server meldete nun eine Pause. Nach dem Abschluss bestätigten App und Server 19 Punkte, 128 m und 3 Minuten 15 Sekunden, getrennte Streckenabschnitte sowie ein Trainingsprotokoll mit HTTP 201.
- Laufsteuerung, Tempo, Trainerfreigabe und „Ernährung“ in der Fußleiste bei 160 % lesbar. Dateiauswahl abgebrochen, synthetisches Bild im Systemdialog gewählt, Auswahl entfernt und Beitrag verworfen. Keine Veröffentlichung.
- Im Web Lektion 1 abgeschlossen. Der Kurslink in der installierten App zeigte 50 % und eine gesperrte nächste Lektion. Nach Ablauf der echten Wartefrist in der Testeinschreibung neu geladen, Lektion 2 geöffnet und abgeschlossen. App und lokale Datenbank zeigten 100 %. Beim Direktaufruf hieß der Lernraum zuvor „Aufgaben“. Nach der Korrektur, Installation und erneutem Öffnen zeigte die Kopfzeile den Kurstitel und die Ansicht 2 von 2 abgeschlossenen Lektionen. Den angepassten Abschlussdialog prüft zusätzlich der Widget-Test.

Die Standortwerte stammen vom Emulator. Das belegt keine GPS-Genauigkeit im Freien, kein Verhalten eines herstellerspezifischen Energiesparmodus und keine iOS-Freigabe. Der Bildtest verwendet ausschließlich die Testdatei.

## Lokaler Aufbau

Ein neu angelegter Android-16-Emulator (API 36, x86_64, 720 × 1600, 320 dpi) lief mit eigenem Datenverzeichnis und eigenem ADB-Server. Flugmodus beim App-Test, lokaler Port über ADB, Laravel-Server auf der Loopback-Adresse mit separater SQLite-Datei. Ausschließlich synthetisches Vereinskonto und Testdaten. Die Bildquelle war virtuell. Es wurden weder ein bestehendes Telefon noch die private Kamera oder das Mikrofon verwendet.

Die ersten Versuche zählen nicht zum Nachweis. Das alte Archiv hatte nach dem Abbruch der Windows-Plugin-Erzeugung keine Android-Registrierung. Trotz zweier erfolgreicher HTTP-Antworten konnte die App die Sitzung nicht speichern. Das Android-Paket wurde aus demselben Vorgänger mit vollständig erzeugter Plugin-Registrierung neu gebaut. Nach Grafikabstürzen bei den Software-Renderern lief das Gerät mit Host-Grafik.

## T35-16 und T46-06 · Update bestanden

1. Den Vorgänger aus `f8c3495d4` (1.0.76, Build 162) als Debug-App mit dem heutigen isolierten Paketnamen `com.airmius.app.qa` und der zugehörigen lokalen Debug-Konfiguration starten. Die API fordert als Mindestversion 1.0.0. Die Einführung überspringen, die Berechtigungen zunächst nicht erteilen und mit dem Testverein anmelden.
2. Unter demselben Konto den eigenen Trainingsbericht, die eigene Rechnung und die Mitfahrt aus dem vorbereiteten Altbestand über die nativen App-Links öffnen. Die Werte in der Android-Oberfläche prüfen.
3. Das signierte Debug-Update auf 1.0.309 (Build 401) über die vorhandene App installieren. Kein Leeren der Daten, keine Neuinstallation. Die von Android gemeldete erste Installation blieb bei 01:20:16 UTC, die Aktualisierung erfolgte um 01:33:37 UTC. Die Startseite öffnete direkt „Mein Verein“. Anmeldung und abgeschlossene Berechtigungseinführung blieben gespeichert. Die Kamera war weiterhin nicht freigegeben.
4. Über dieselben drei Links und anschließend die Vereinsinventarseite navigieren. Vorher und nachher stimmten Titel, 37 Minuten und 5,1 km beim Hallentraining, Nummer QA-27-162 mit 38,75 EUR und Vereinszuordnung sowie Start, Ziel und „Kosten noch nicht angegeben“ bei der Mitfahrt. Die drei Detailanfragen lieferten jeweils HTTP 200.

Der Versuch deckt ein Android-Debug-Update auf demselben lokalen Server ab. Es gab keinen Store-Release, keine iOS-Installation und keine Migration eines produktiven Datenbestands. Das Gerät diente der Prüfung dieser konkreten Wege. Die zusätzlichen Moduländerungen der parallel laufenden Tests sind über die gemeinsame Flutter-Testsuite abgedeckt.

## Kamera und Inventar

Für Verein A wurde genau ein „QA 27 Hallenball“ mit Bestand 1 und signiertem Artikelcode im Testsystem angelegt. Im Inventar den Scanner öffnen und die Kamera ablehnen. Die App erklärt den fehlenden Zugriff und zeigt „Einstellungen öffnen“ und „Erneut versuchen“. Zurück zum Inventar, Scanner erneut öffnen, nochmals ablehnen. Über die Schaltfläche in den Android-App-Einstellungen die Kamerafreigabe nur während der Verwendung erteilen und zurückgehen. Der Scanner nahm den Kamerabetrieb wieder auf. Die erste Gegenprobe mit virtueller Raumansicht zeigte das Livebild und den Suchrahmen.

### T46-04 · Erneuter Aufruf und Freigabe bestanden

Für den vollständigen Durchlauf diente ein signierter QR-Code als Eingabe der emulierten Rückkamera. Die Android-App erhielt echte Kamerabilder über den Scanner. Der Test hat keine erkannte Zeichenkette direkt an Flutter übergeben. Im ersten Versuch erschien der Code abgeschnitten. Mit der vollständig sichtbaren Vorlage funktionierte der Scan. Für das verwendete Testgerät mit Kameraquelle `imagefile` lag ein 57 × 57 Module großer Code mit sechs Pixeln pro Modul auf einer weißen Fläche von 1280 × 960 Pixeln, zentriert um x = 360 und y = 480.

Nachdem die Kameraerlaubnis des Testpakets zurückgesetzt worden war, wurden Ablehnung, erneutes Öffnen, zweite Ablehnung und anschließende Freigabe über die sichtbaren Systemeinstellungen nochmals in einem Durchgang geprüft. Direkt nach der Rückkehr zeigte die App genau eine Ergebniskarte für den Hallenball mit „1 von 1 verfügbar“. „Ausleihen“ war eine eigene Aktion. Das Serverprotokoll enthielt in diesem Durchgang genau einen Scan.

### T27-03 · Neuausstellung und Widerruf bestanden

| Aktion im selben Testkonto | Ergebnis |
| --- | --- |
| Erstes vollständiges Bild vor dem Zurücksetzen der Berechtigung | Ein Scan mit 200 und dem richtigen Artikel |
| Durchlauf nach der erneuten Freigabe | Ein weiterer Scan mit 200, derselbe Artikel |
| „QR neu ausstellen“ bestätigen und den unveränderten alten Code vorzeigen | 404, Hinweis auf ungültigen Code, keine automatische Anfrageschleife |
| Neue signierte Vorlage verwenden und „Weiter“ antippen | 200, derselbe Artikel mit unverändertem Bestand |
| „QR widerrufen“ bestätigen und diesen Code erneut vorzeigen | 410, „Code erkannt, aber dieser Inventarcode wurde widerrufen.“ |

Die Nachkontrolle in der lokalen SQLite-Datenbank ergab `quantity_available = 1`, gesetztes Widerrufsdatum und null Einträge in `club_inventory_loans`. Aufnahmen unter realen Lichtbedingungen und eine physische iPhone-Kamera sind damit nicht geprüft.

### Bildschirmleser und Anmeldung · Runde 28

Die Nachprüfung erfolgte im Android-16-Emulator mit der installierten QA-App 1.0.309, Build 401, und einem zweiten, synthetischen Sportlerkonto. Die Systemoberfläche war englisch, die App deutsch. TalkBack war aktiv. Über die Entwickleroption zur Anzeige der Sprachausgabe wurden die vom Dienst ausgegebenen Texte geprüft. Das Gerät lief ohne Audio. Aussprache, Klang, iOS und Bedienung ausschließlich mit Wischgesten wurden nicht bewertet.

**T01-07** · Nach dem erfolgreichen Abmelden des Vereinskontos führte die Zurück-Taste aus der App. Die über die Paketverwaltung aktualisierte App und der anschließende Kaltstart ohne Löschen der Daten zeigten das leere Anmeldeformular. Der alte Link zu Event 1 meldete „Anmeldung erforderlich“. Der lokale Server verzeichnete nach dem Logout bis zum erneuten Login keine weiteren Zugriffe auf Vereins- oder Veranstaltungsdaten. Der vorherige Browsernachweis aus Runde 20 bleibt gültig.

**T35-07 und T46-02** · Die Symbole für Sprache und Design wurden mit ihren Namen ausgegeben. Vor der Korrektur blieb der Fokus nach dem leeren Absenden bei der Sprachauswahl. Jetzt verwenden beide Eingaben die Fehleranzeige ihres Textfelds. Die Ausgabe enthielt „Bitte gib dein Passwort ein.“ und „Bitte gib eine gültige E-Mail-Adresse ein.“. Der Fokusrahmen umschloss das E-Mail-Feld und dessen Fehler. Die Testadresse wurde dort direkt eingegeben, die Eingabetaste wechselte zum maskierten Passwortfeld. Die nächste Bestätigung öffnete nach erfolgreicher Anmeldung den Feed. Der Widgettest prüft außerdem eine fehlende Passworteingabe und genau einen erfolgreichen Aufruf.

Beim Öffnen des Links zur Veranstaltung „QA Hallentermin“ mit der angemeldeten Sitzung meldete TalkBack beim Wechsel mit Tab „Zum Kalender hinzufügen“, „Button“, „Zusagen“ und „Button“. Nach Bestätigung folgten „selected“ und „Zugesagt. Teilnahme gespeichert.“. Die lokale API meldete 200. Eine schreibgeschützte Abfrage fand genau eine Teilnahme mit dem Status `yes`. Auch nach erneuter Paketinstallation ohne Datenlöschung zeigte der Termin eine Zusage und die ausgewählte Antwort. Bei ausgebuchten Terminen prüft ein Widgettest gesondert die angesagte Warteliste. Die Bestätigung richtet sich nach der Serverantwort.

**T35-04** · Die Rohwerte `scheduled`, `training` und `private` wurden durch „Geplant“, „Training“ und „Nur Team“ ersetzt. Datum und Beschriftungen nutzen die Sprache der App. Bei einer Systemschriftgröße von 160 Prozent brachen Uhrzeit und Zähler mitten im Wort um, die Auswahl zeigte „Zusa…“. Der erneute Test mit demselben Termin zeigte die komplette Uhrzeit und alle vier Antwortaktionen ungekürzt. Tests bei normaler Schrift und 160 Prozent prüfen die Anordnung. Anschließend wurden die Systemschrift auf 100 Prozent zurückgestellt, TalkBack deaktiviert und das Testgerät beendet.

### Weitere Gerätefälle

T35-15 hat einen Nachweis zur Kamera. Der Umgang mit Fotos, Dateien und Standort bleibt teilweise ungeprüft. Für T35-04 fehlt weiterhin ein vollständiger Vergleich aller relevanten Ansichten bei kleiner Breite und im Querformat.
