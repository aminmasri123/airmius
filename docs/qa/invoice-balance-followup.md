# T37-02 · Rechnung bis zum vollständigen Ausgleich

**15.12.2026 · Runde 29** · [Ausgangspunkt in Modul 10](module-10.md)

Der Verein erstellte im Web eine Rechnung über 80,35 EUR. Flutter öffnete die tatsächlichen Laravel-Nachrichten zu Erstellung und Teilzahlung über den simulierten Push-Eingang. Beide Male stimmten Rechnungsart, ID, Titel, Betrag und PDF-Signatur. Nach 12,15 EUR Barzahlung zeigten Flutter, Vereinsansicht und Mitgliederansicht 68,20 EUR offen. Die Webnachricht öffnete unter „Zahlungen“ die markierte Zeile derselben Rechnung.

Mit einem Mitglied aus Verein B führte dieselbe Adresse zu keiner fremden Rechnung. Die API verweigerte Details und PDF mit 404. Auch der direkte Webdownload wurde abgewiesen. Das zweite Zahlungsformular im Verein schlug den Restbetrag von 68,20 EUR vor. Nach dessen Erfassung zeigten beide Webansichten „Bezahlt“, die Mitglieder-API meldete 80,35 EUR erhalten und 0,00 EUR offen.

Erweitert wurde nur `tests/Browser/club-invoices-bridge.spec.mjs`. Kein nachgewiesener Produktfehler. Alle Konten und Buchungen waren synthetisch. Der Flutter-Test lief bei 390 × 844 mit lokaler Laravel-API und ersetzter Dateiauswahl. Echte Push-Zustellung und native PDF-Anzeige bleiben ungeprüft. Den vollständigen Ausgleich prüften Web und API.

- Isolierte Kopie auf 127.0.0.1:44913 mit SQLite, `seed-members`, lokalem Login-Ziel Nachrichten und `AIRMIUS_QA_FLUTTER_BRIDGE=1`. Aufruf `node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/invoice29.config.cjs invoice29.spec.mjs --grep T37-02` je Projekt.
- Edge bestand bei 390, 768 und 1440 Pixeln. Bei 768 Pixeln endete der erste Lauf während des Seitenwechsels nach fünf Sekunden. Der Nachlauf mit maximal 20 Sekunden für dieselbe Zielprüfung bestand vollständig.
- `flutter test --no-pub --concurrency=1 test/member_invoices_test.dart` bestand 10/10. PHPUnit 11.5.56 mit `--do-not-cache-result` und SQLite `:memory:` bestand 51/51 mit 578 Assertions in MemberBillingInvoiceAccessTest, ClubMembershipInvoiceWorkflowTest, ClubInvoiceLedgerRegressionTest, ClubInvoicePaymentStatusTest, ClubInvoiceReconciliationAuditTest und ClubExternalMemberInvoiceTest.
