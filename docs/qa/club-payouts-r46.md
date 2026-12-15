# T33-21 · Vereinskonten und Vereinsauszahlungen in Flutter

15.12.2026 · Runde 46 im Arbeitsbaum `chat-upload-hotfix`. Ergänzung zu [Verwaltungslisten R45](admin-lists-r45.md) und [Sichtbarkeit R39](payout-visibility-r39.md). Die beiden bisher fehlenden Flutter-Wege für Vereinskonten und Vereinsauszahlungen sind umgesetzt. Die Verkäuferauszahlungen bleiben ein separater Ablauf. Die Einzelbelege betreffen auch T33-15 und T34-10.

## Bedienung und Berechtigungen

Die Commerce-Verwaltung öffnet über den Bereich für Berichte und Verwaltung die Seite `AdminClubPayoutsScreen`. Sie bietet auf Deutsch, Englisch, Französisch und Arabisch zwei getrennte Listen. Voraussetzung für diesen Zugang ist `subscriptions.manage`. Der API-Controller prüft denselben Webablauf über die gleich geschützten Routen. Das alleinige Recht `marketplace.manage` reicht dafür nicht.

- **Kontoprüfungen** zeigen 20 offene Konten je Seite. Wer das Konto eingereicht hat, sieht keine Bankdaten und kann weder bestätigen noch ablehnen. Der zweite Prüfer gleicht Inhaber und IBAN mit dem Banknachweis ab und bestätigt die Entscheidung gesondert.
- **Verkaufspositionen** zeigen 50 offene Positionen je Seite. Die App bereitet die Zuordnung zum bestätigten Konto vor und lädt die Seite neu. Erst bei übereinstimmender Konto- und Vereins-ID einer vorbereiteten Position erscheinen Bankdaten, der vom Server berechnete Betrag und der Verwendungszweck `AIR-V-{id}`. Fehlt das zugeordnete Konto, gibt es einen Prüfhinweis ohne Zahlungsaktion. Beide Seitenzähler bleiben bei der Navigation voneinander unabhängig.
- **Buchung** setzt eine außerhalb von Airmius ausgeführte Überweisung voraus. Die Bestätigung benötigt eine Bankreferenz mit höchstens 160 Zeichen. Überlange Eingaben werden nicht still abgeschnitten. Eine unausgeführte Vorbereitung lässt sich nach Rückfrage verwerfen. Keine dieser Aktionen erteilt einen Bankauftrag.
- **Unterbrechung** schließt bei Sitzungswechsel und beim Wechsel in den Hintergrund die offene Bestätigung und entfernt eine dort eingegebene Referenz aus dem Formular. Nach Rückkehr aus dem Hintergrund lädt die App neu. Abgelaufene Sitzungen und verspätete Antworten bringen keine alten Bankdaten zurück. Fehlertexte kommen aus der lokalen Übersetzung. Bei unklarer Rückmeldung fordert die App zum erneuten Abruf der Liste auf. Der gemeinsame Transport behandelt beide Schreibpfade als Finanzaktionen ohne Offline-Speicherung und ohne automatischen Wiederholungsversuch.

## Vertrag

`app/Http/Controllers/ClubPayoutController.php` bildet die Web- und API-Antworten aus denselben sichtbaren Positionen und Konten. Der bestehende Webweg behält Inertia und Weiterleitungen. Die API hat die Basis `/api/v1/admin/commerce/club-payouts`.

| Methode | Zweck | Ergebnis |
| --- | --- | --- |
| GET mit `review_page` und `page` | Bankdaten nur für notwendige Prüfungen und passende vorbereitete Konten auf der aktuellen Seite | `data.accounts`, `data.reviewPage`, `data.items` mit Seitenangaben, privates `no-store` |
| PUT `/accounts/{account}` | `status` ist `verified` oder `rejected` | `data.ok` nach erfolgreicher Prüfung |
| POST `/items/{item}` | `action` ist `prepare`, `release` oder `paid`, mit `account_id` und bei `paid` zusätzlich `reference` | `data.ok` nach erfolgreicher Buchungsänderung |

Die API benötigt Authentifizierung und das Webrecht. Für beide Schreiboperationen gilt `throttle:payment-actions`. Keine Änderung an der Berechnung von Provisionen, der Auszahlungsfrist oder den bisherigen Regeln für die Kontoverifizierung.

## Lokale Tests

Die PHP- und Flutter-Tests liefen in der separaten Prüfkopie `r41-geraete` mit den aktualisierten Dateien und `TEST_TOKEN=qa46pay`. Testwerte dienten ausschließlich der Simulation. Es gab keinen externen Abruf, keine Überweisung, keine Zustellung und keine Änderung realer Daten.

- **7/7 PHP mit 262 Assertions** unter PHP 8.4.27 mit eigenem Testschlüssel, `APP_ENV=testing`, SQLite `:memory:`, leerer DB-URL, isolierter Testansicht und Array-Mailer. `php -d memory_limit=512M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --no-coverage tests/Feature/MobileClubPayoutsTest.php tests/Feature/ClubPayoutAccountTest.php tests/Feature/ClubPayoutVisibilityTest.php`. Getrennte Konten, fehlende Anmeldung, Marktplatzrecht ohne Verwaltungsrecht, Eigenprüfung, unzulässige Zuordnung, ungültige Seiten, Konto 21 und Position 51, Rücksprung nach dem letzten Prüfauftrag, Pflichtfeld und Längenlimit, 409 bei doppelter Entscheidung und doppelter Buchung. Im selben Datenbestand wurde über die API vorbereitet, verworfen, über den Webweg erneut vorbereitet und per API genau einmal als ausgeführt erfasst. Der Webabruf zeigte anschließend keine Bankdaten mehr. Die bekannten PHP-Startwarnungen zu zwei Session-Einstellungen blieben bestehen.
- **12/12 Flutter** mit `flutter test --no-pub --reporter=expanded --concurrency=1 test/admin_club_payouts_test.dart` unter `mobile/airmius_mobile`. Echter Client und echte Seite mit synthetischem Testtransport. Bestätigen, Ablehnen, Abbrechen, Zurück, unabhängige Seiten, Betrag 12,55 EUR, Kontofehler, Referenz, Doppelbestätigung, unklare Rückmeldung, Rechteverlust, verspätete Antwort nach Sitzungsablauf, Hintergrund und Rückkehr. 320, 390 und 768 logische Pixel Breite bei 640 Höhe und 130 Prozent Textgröße, schmale Ablehnung zusätzlich in Englisch, Französisch und Arabisch mit RTL. Der Transporttest prüft für beide Schreibwege keine Warteschlangeneinträge und je nur einen Versuch bei Verbindungsfehler. `dart analyze lib/screens/admin_club_payouts_screen.dart test/admin_club_payouts_test.dart` ohne Befund.
- **3/3 Edge** mit der bestehenden `tests/Browser/club-payout-visibility.spec.cjs` im temporären Verzeichnis `tmp/qa46pay`, `node node_modules/@playwright/test/cli.js test -c tmp/qa46pay/config.cjs`. Desktop 1440 × 900, Tablet 768 × 1024 und Smartphone 390 × 844. Die echte Vue-Komponente verwendete den lokalen Inertia-Ersatz bei gesperrtem Netzwerk. Eigenprüfung, Zielkonto, abweichender Verein, leere Referenz, Vorbereitung, Verwerfen und Navigationslinks bestanden unverändert.

## Prüfgrenzen

Webkomponente, Laravel-HTTP-Tests und Flutter-Widget liefen getrennt. Der Flutter-Test steigt direkt in die Auszahlungsseite ein. Er belegt weder die gesamte Menünavigation noch eine gemeinsame Gerätesitzung mit Laravel. Die Doppelaktionen erfolgen nacheinander oder als zwei Aufrufe derselben Bestätigung. Ein Belastungstest mit konkurrierenden Bankbuchungen, physische Geräte, Betriebssystem-Vorschaubilder, eine echte Banküberweisung und die fachliche Prüfung realer Bankbelege gehören nicht zu diesem Nachweis. Die zwei Listenlücken aus R45 sind damit geschlossen. Die vollständige Abnahme aller Verwaltungslisten und der gesamten Datenschutzprüfung bleibt getrennt zu bewerten.
