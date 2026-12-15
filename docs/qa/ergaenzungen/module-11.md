# Modul 11 · Ergänzende Integrationsprüfung

14.12.2026 · Windows · c7b9165e1 mit lokalen Änderungen · T27-09/10, T34, T35, T46. Keine Freigabe der Gesamtmatrix.

## Helfereinsatz und Kalender

ClubStaffSchedulingController::signupAssignment prüft Vereinszuordnung, Sichtbarkeit und aktive Mitgliedschaft. Die Teamzielgruppe wird innerhalb des Vereins geprüft. FamilyCalendarController referenziert ClubStaffAssignment. ClubStaffSchedulingTest enthält Fälle für Teammitglieder, Nachrücken und persönlichen Kalender. Eine automatische Aktualisierung von Aufgaben oder Pflichtstunden ist im untersuchten Anmeldepfad nicht belegt.

Offen bleibt die Reise mit einem Mitglied aus Team zwei und einem ausgeschlossenen Vergleichsteam. Anmeldung, Warteliste, Nachrücken, Tausch und Abmeldung gegen Aufgaben und Kalender prüfen. Geplante und bestätigte Stunden getrennt kontrollieren, auch bei Vertretung und gesperrter Periode.

## Behobener Vereinswechsel

In ClubStaffScheduling/Index.vue und VolunteerShiftTaskPlannerSuiteScreen konnte der Wechsel während einer laufenden Anfrage den neuen Abruf überspringen. Flutter behielt bei Fehlern alte Daten und Verwaltungsaktionen. Kein Nachweis unberechtigter Serverzugriffe. Beide Oberflächen sperren die Auswahl während laufender Anfragen. Web verwirft Kommentarentwürfe und Personenauswahl. Flutter leert vor dem Abruf Schichten, Personen, Teams, Termine, Anfragen und Rechte auch beim automatischen Wechsel nach dem Anlegen.

## Testnachweise

- node --test tests/staff-club-switch.test.mjs bestanden. Vue-Skript mit simulierten Refs, gesperrtem Wechsel und abgelehntem GET. Kein Browserlauf.
- In mobile/airmius_mobile mit synthetischen Testdaten bestand flutter test --no-pub --concurrency=1 mit 32 Tests aus folgenden Dateien unter test/.
  - staff_club_switch_test.dart, club_inventory_qr_scanner_test.dart, inventory_checkout_dialog_test.dart, club_task_editor_test.dart
  - club_governance_mobile_test.dart, club_governance_meetings_mobile_test.dart, club_newsletter_management_test.dart, club_announcement_placeholder_test.dart
- Abschließend flutter test --no-pub --concurrency=1 test/staff_club_switch_test.dart in beiden Varianten bestanden. 375 × 860 LTR sowie 768 × 860 RTL mit 150 % Schrift. Leere Planung mit Verwaltungsrecht, Wechsel, gesperrte Auswahl und verzögerte 403 ohne alte Verwaltungsaktion. Erste Assertion um die Ausblendanimation korrigiert. Ein überlappender Zusatzlauf scheiterte am Flutter-Testcache.
- Offline fehlten process 5.0.6 und webdriver 3.2.0. Lokale Auflösung mit 5.0.5 und 3.1.0, Lockdatei wiederhergestellt. Windows meldete fehlende Plugin-Symlinks. Kein Gerätebuild.
- PHP 8.4 -n -l app/Http/Controllers/Api/V1/ClubStaffSchedulingController.php bestanden. Laravel-Featuretests wegen fehlendem vendor/autoload.php und Browserlauf wegen fehlendem node_modules und Backend nicht ausgeführt.
- Ergänzend geprüft wurden QR-Format und Fremdcodes, Ausleihmenge und Terminoption, Aufgabenformular in vier Sprachen, Gremien, Sitzungen, simulierter Newsletter mit Bounce und Vereinsplatzhalter. T22, T24, T26, T27, T36-03, T37-05 und T45-05 bleiben für die durchgängige Prüfung im Hauptauftrag offen, einschließlich Empfängertrennung, Tastatur und Desktopbrowser.
