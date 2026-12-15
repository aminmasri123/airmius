# T33-21 · Auswahl in Zahlungsverwaltung und Betriebskostenverträgen

**15.12.2026 · Runde 33 · Die untersuchten Auswahlwege sind lokal bestanden.** Der Gesamtfall bleibt teilbelegt. Die offenen Bereiche und die Liste der weiteren Verwaltungswege stehen in [Runde 32](admin-list-parity.md).

## Befunde und Korrekturen

Die Webansichten lieferten höchstens 250 Nutzer, Vereine und Rechnungen bzw. 250 Verantwortliche. Ein älterer Eintrag fehlte auch beim nachträglichen Bearbeiten eines Vertrags. Die API bot schon eine blätterbare Suche. Die App konnte aber die verantwortliche Person eines Vertrags weder auswählen noch entfernen. Beim Wechsel von Verein oder Zahler behielt sie die zuvor gewählte Rechnung. Die Web- und API-Buchung prüften nur, ob die übermittelten IDs existierten. Im ersten isolierten Lauf scheiterten alle vier neuen Gegenproben. Der Web-POST akzeptierte die Rechnung eines anderen Vereins.

- Die beiden Webansichten fragen jetzt bei Bedarf über ihre bestehenden GET-Routen ab. Der gemeinsame [Suchdienst](../../app/Services/AdminAssignmentLookup.php) liefert 25 Treffer pro Seite mit Gesamtzahl, stabiler Reihenfolge und `Cache-Control: private, no-store`. Nutzer sind über Namen oder E-Mail auffindbar, Vereine über Namen und Rechnungen über Nummer oder Titel. Die App verwendet denselben Dienst unter `/api/v1/admin/backoffice?lookup=…`. Eine Suche über zugeordnete Tarifnamen ist der Abo-Verwaltung vorbehalten.
- Für die Zahlung ist die Rechnungswahl erst nach Verein und Zahler verfügbar. Wechsel oder Entfernen der Auswahl hebt die Rechnungszuordnung auf. Die Suche und die transaktionale Prüfung vor dem Buchen verwenden dieselbe Regel. Die Rechnung muss offen, ausstehend oder überfällig sein und dem gewählten Verein gehören. Eine ausdrücklich hinterlegte zahlende Person hat Vorrang vor dem begünstigten Mitglied, wie im [Beitragslauf](../../app/Services/ClubContributionInvoiceRunService.php). Ohne angegebenen Zahler gilt die Zuordnung zum Mitglied oder zum im selben Verein verknüpften externen Mitglied. Eine Vereinsrechnung ohne persönlichen Empfänger bleibt wählbar. Zahlungen ohne Rechnung sind weiter möglich. Eine persönliche Rechnung ohne Verein lässt sich keinem beliebigen Verein zuordnen.
- Nur `billing.manage` erlaubt die Verwaltung von Zahlungen. Bei den Betriebskostenverträgen dürfen `finance.edit` und `system.manage` die Personenauswahl benutzen. Die Leseberechtigung `finance.view` gewährt keinen Zugriff auf die Suche. Der Web-Vertragsweg liefert weder Vereins- noch Rechnungstreffer.
- In Flutter führten beide neuen Speichertests zunächst zu `A TextEditingController was used after being disposed`. Die beiden Dialoge warten jetzt auf das Ende der Schließanimation, bevor sie die Eingabefelder freigeben. Die Vertragsverwaltung kann die verantwortliche Person suchen, entfernen und ersetzen.

## Lokale Nachweise

**Laravel mit PHP 8.4.27 und PHPUnit 11.5.56** unter Windows. Eigener Testschlüssel, `APP_ENV=testing`, `TEST_TOKEN=qa33selection`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, leere DB-URL, Mail, Sitzung und Cache im Speicher sowie synchrone Queue. **26/26 Tests mit 532 Assertions bestanden**, davon fünf neue Tests. Der PHP-Start meldete zwei veraltete lokale Session-INI-Werte.

```text
php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --display-skipped tests/Feature/AdminAssignmentLookupTest.php tests/Feature/MobileBackofficeParityTest.php tests/Feature/MobileAdminBackofficeApiTest.php tests/Feature/AdminManagementBoundaryTest.php
```

Der [Auswahltest](../../tests/Feature/AdminAssignmentLookupTest.php) erreicht für alle drei Arten Seite 11 mit dem 251. Treffer und findet denselben Eintrag direkt über die Suche. Die Personenauswahl wird auch auf der Vertragsroute geprüft. Gegenproben umfassen reine Leser, sachfremde Listen, zu lange Suchbegriffe, unvollständigen Rechnungskontext, falsche Person, fremden Verein, bereits bezahlte und stornierte Rechnungen. Abgewiesene Buchungen hinterlassen weder Zahlung noch Änderung des Rechnungsstatus. Separate Positivfälle decken Sammelrechnung ohne persönlichen Empfänger, benannte Person, abweichenden Beitragszahler und verknüpftes externes Mitglied ab.

**Edge mit Laravel und SQLite auf 127.0.0.1:44917**. Temporärer Vite-Build und Playwright-Skript `assignments-local.spec.mjs` im isolierten Spiegel `tmp/qa15-family`. **3/3 bestanden** bei 1440 × 900, 768 × 1024 und 390 × 844. Die anfängliche Smartphone-Fixture kollidierte bei einer generierten Mailadresse mit einem früheren synthetischen Datensatz. Der endgültige Lauf verwendet pro Durchgang eigene, eindeutige Testadressen und prüft das Vorhandensein der Ziele.

1. Lokaler Plattformadmin mit zweitem Faktor und erneuter Passwortbestätigung. Je Durchgang eine gesuchte Person, ein Verein und eine ältere offene Rechnung hinter je 250 weiteren Einträgen. Dazu je eine ähnlich benannte Rechnung für einen anderen Zahler und einen anderen Verein.
2. Unter `/admin/payments` Verein und Zahler suchen, Rechnungen durchblättern und den eindeutigen älteren Treffer wählen. Zahler entfernen und prüfen, dass die Rechnung verschwindet. Beide erneut wählen, 12 EUR mit Methode `manual` erfassen und die drei IDs in der isolierten Testdatenbank vergleichen. Die Rechnungsansicht zeigt elf Seiten für die 251 gültigen Treffer.
3. Unter `/admin/operating-contracts` einen Vertrag mit dem gesuchten Verantwortlichen anlegen. Zuordnung im gespeicherten Datensatz und nach Neuladen im Bearbeitungsdialog kontrollieren, entfernen, speichern und die leere Zuordnung erneut prüfen. Keine horizontale Seitenverbreiterung an den geprüften Formularschritten.

**Flutter** im Verzeichnis `mobile/airmius_mobile` mit lokaler SDK-Installation und simuliertem Transport. **10/10 bestanden** und Analyse ohne Befund. Die beiden neuen [Widget-Tests](../../mobile/airmius_mobile/test/admin_assignment_lookup_test.dart) prüfen auf 390 × 844 den Seitenwechsel, Rückkehr zur ersten Suchseite, die übertragenen Vereins- und Zahlerfilter, die zurückgesetzte Rechnung und die beim Speichern übertragenen IDs. Die vorhandene Gegenprobe prüft die Vertragsansicht ohne Schreibrechte.

```text
flutter test --no-pub --concurrency=1 --reporter=expanded test/admin_assignment_lookup_test.dart test/admin_subscription_invoice_payment_test.dart test/native_admin_parity_test.dart
flutter analyze --no-pub lib/screens/admin_backoffice_screen.dart test/admin_assignment_lookup_test.dart lib/core/airmius_api_client.dart
```

## Grenzen

Die bisherigen Startlisten `users` und `clubs` im allgemeinen API-Dashboard bleiben für ältere Clients auf 250 begrenzt. Die aktuellen Auswahldialoge nutzen die paginierte Suchfunktion. Die globale API-Rechnungssuche ohne Kontext bleibt für berechtigte Zahlungsadmins kompatibel. Ein teilweise übermittelter Kontext wird abgewiesen. Die Zuordnung beim Speichern wird auch für ältere Clients geprüft.

Keine echte Zahlung, Bankverbindung, externe Zustellung, produktive Daten oder Änderung von Altbuchungen. Kein Gerät mit Live-API und kein vollständiger Vergleich aller Exporte, Listen und Detailaktionen aus T33-21.
