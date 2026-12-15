# Modul 10 · Ergänzende Integrationsprüfung am 14.12.2026

Windows, Arbeitskopie 6ed7, Basis c7b9165e1. Nach Abstimmung auf SEPA-Rückgabe, Rechnung und Mitgliederportal begrenzt. Dieser Bericht dient als separater Testnachweis und Änderungsprotokoll für die Zusammenführung. Keine Änderung der zentralen Matrix oder MVP-Freigabe.

## Prüfkette

T20-06/08/12, T21-11/13, T42-01/03 und T34. Neuer Test in ClubSepaSettlementTest mit Rechnung über 100 EUR, 20 EUR bar, freigegebenem Lauf über 80 EUR und identischer zweiter Rückgabe. Erwartet werden nach Eingang 0 EUR offen, danach 80 EUR offen trotz 3,50 EUR Bankgebühr, 20 EUR erhalten und kein Zugriff der Finanzprüferin auf die persönliche Rechnungsdetail-API. Invoice berechnet outstanding_amount, Settings/Index.vue nutzt ihn für die Überweisung, billing_detail_screen.dart für die Detailansicht.

ClubSepaReturnImportService bindet den Import an Lauf, Nutzer, Datei und Ablaufzeit und prüft den Zustand erneut unter Sperre. Statische Prüfung für T42-04. Der neue Test beginnt bei der Einzelverbuchung, ohne Bankdatei.

## Bereits vorgenommene Änderungen und Testläufe

- Flutter behielt nach einer Ausnahme beim Dateiauswählen die alte Datei, Vorschau und Bestätigungen. Der Fehlerpfad verwirft diese Daten jetzt. Normales Abbrechen bleibt unverändert. Im App-Verzeichnis bestanden mit flutter test --no-pub --concurrency=1 --reporter expanded die Dateien test/sepa_return_import_widget_test.dart und test/sepa_return_import_client_test.dart (8 Tests) sowie separat test/member_invoices_test.dart (4 Tests). Simulierte HTTP-Antworten, XML, CSV, fehlende Verknüpfung, Übertragungsfehler, 390 Pixel Breite. Offline-Paketauflösung mit process 5.0.5 und webdriver 3.1.0, Lockdatei wiederhergestellt. Windows meldete fehlende Plugin-Symlinks, Widgettests liefen dennoch.
- Web ließ leere und übergroße Dateien bis zum Upload zu. ClubSepaReturnImport.vue prüft vorab die Laravel-Grenze von 2048 KiB und verwirft die alte Freigabe. node --test tests/Frontend/sepaReturnSelection.test.mjs bestand 4 Fälle mit 0, 1, 2097152 und 2097153 Bytes. Direkter Test der Vue-Auswahlfunktion ohne DOM. Vue-Compiler im lokalen npm-Cache nicht verfügbar.
- Laravel unter PHP 8.4.27 mit APP_ENV=testing, SQLite :memory:, Array-Mailer und synthetischen Daten. Erster Lauf bei 128 MiB abgebrochen. 91 Tests mit 1386 Assertions bestanden, einschließlich des neuen Integrationsfalls. Befehl für den erfolgreichen Lauf war php -d memory_limit=512M vendor/bin/phpunit tests/Feature/ClubSepaSettlementTest.php tests/Feature/MemberBillingInvoiceAccessTest.php

## Offene Integration

T37-02/03 und T48-04 bleiben offen. Nach Zusammenführung im Browser und auf Gerät dieselbe Rechnung vor und nach Rückgabe aktualisieren, PDF, Journal, Storno und Benachrichtigung vergleichen. Kein echter Bankkontakt. Keine vollständige Prüfung von RTL, großer Schrift, Tastatur, Desktop, Tablet, Parallelzugriff oder Gerätewechsel. Die übrigen Matrixfälle verbleiben im Hauptauftrag.
