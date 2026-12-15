# Modul 09 – Ergänzende Integrationsprüfung am 14.12.2026

Windows, Checkout 2215/airmius, abgelöst auf c7b9165e1, anfangs sauber. Auftrag wegen zweiter Modulbearbeitung auf Aufnahme → Mitgliedskarte → eigener Beitragsnachweis eingegrenzt. Bereits entstandene Änderungen lokal behalten. Keine Änderung gemeinsamer Protokolle oder der Abnahmematrix. Kein Push oder Deployment.

## Befunde und lokale Änderungen vor der Eingrenzung

- T08-08/10, T34-02. In MemberCardScreen._loadClubs führte eine fehlende explizite Vereins-ID bisher zur ersten Listenzeile. Bei Prüfrechten konnte so ein fremder Link im falschen Verein geprüft werden. Keine erfolgreiche Fremdfreigabe nachgewiesen. Flutter wählt bei fehlendem Ziel keinen Ersatz, übernimmt beim Aktualisieren den aktuellen Verein, sperrt den Wechsel während der Prüfung und löscht beim Wechsel Token und Termin. Neuer Widgettest bei 320 px erwartet nur den Listenabruf. Positivfall bei 390 px verwendet ein gültiges synthetisches Ablaufdatum.
- T08-08. Profile.vue und member_card_screen.dart zeigten abgelaufene Codes bei ausbleibender Erneuerung. QR nun nur mit Restlaufzeit, Flutter deaktiviert auch das Kopieren. Beim Laden oder Rotieren entfernen beide Clients die Karte nach 401/403/404. Der Server prüft bereits Verein, Ablauf und aktive Mitgliedschaft in ClubMemberCardController. Keine Serveränderung.

## Tatsächlich ausgeführt

- Flutter im Verzeichnis mobile/airmius_mobile mit simulierten Transporten. flutter test --no-pub --concurrency=1 test/member_invoices_test.dart test/widget_test.dart --name 'member card|membership application supports|membership deep links|guardian opens the club|invoice' --reporter expanded. 12/12 bestanden. Vier persönliche Rechnungsfälle (Detail, Rückfrage, Seitenwechsel, Abgrenzung Abo), drei Vereinsrechnungsfälle einschließlich Teilzahlung, geschützter Antrag, Elternnavigation, zwei Kartenfälle und Antrag mit großer RTL-Schrift. Zwei Kartenfälle zuvor separat bestanden, nicht doppelt gezählt. T08-03/08/10, T19-08, T34/T35/T46 und T48-01 nur in Teilaspekten. Keine echte Zahlung oder Nachricht.
- Flutter pub get --offline scheiterte nach Paketauflösung an Windows-Symlinks. Tests nutzten die erzeugte Paketkonfiguration mit process 5.0.5 und webdriver 3.1.0 aus dem Cache. Automatische Lockfile-Änderung zurückgenommen.
- Node 26, isoliert die tatsächliche Funktion updateMemberCardCountdown aus Profile.vue mit fester Uhr und simuliertem loadMemberCard ausgeführt. Bei 60 s Anzeige 1:00 ohne Rotation, bei 20 s 0:20 und eine Rotation, bei Ablauf und ungültigem Datum leere Anzeige, keine zweite Anfrage im Wartefenster. Bindung des QR-Bildes an den Countdown im Quelltext geprüft. Alle vier Fälle bestanden. Kein Vue-Rendering.
- PHP 8.4 -l bestanden für routes/api.php, ClubMemberCardController, MemberBillingInvoiceController und ClubMembershipLifecycleIntegrationTest. PHP meldete veraltete session.sid-Einstellungen. Nur Syntax und Quellprüfung.

## Offene Integration

T48-01 in tests/Browser/pdf-qa-billing.spec.mjs beginnt mit vorbereiteten Konten. Der Fall allein belegt weder Antrag noch Karte. Mit demselben synthetischen Konto Antrag stellen, im richtigen Verein genehmigen, Mitgliedschaft neu laden, QR in beiden Clients prüfen und eigene Vereinsrechnung über /api/v1/billing/invoices und den Download mit kind=club_invoice abgleichen. Nach Austritt Karte sperren und berechtigten Altbeleg erhalten. Fremdverein, reine E-Mail-Übereinstimmung, externe Verknüpfung, Dublette und Elternrechte separat gegen Laravel prüfen. Elternnavigation belegt keine Rechnungsberechtigung.

Kein vollständiger Durchlauf. Composer offline fehlte mindestens aws-crt-php, vendor/autoload.php und node_modules fehlten beim Start. PHPUnit, Playwright, Desktop/Tablet, Tastatur, echte Kamera, gerenderte Fehler- und Ablaufzustände sowie serverseitige Mandantentrennung offen. Keine Datenbank- oder Provideraufrufe. Übrige Matrixfälle einschließlich T18 und T37-09 bleiben beim Hauptauftrag. Vor Übernahme die beiden Kartenänderungen mit dem zweiten Checkout abgleichen.
