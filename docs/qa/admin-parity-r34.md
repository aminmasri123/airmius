# T33-21 und T34-05 · Rechnungsverwaltung im Web und in Flutter

**15.12.2026 · Runde 34 · Der untersuchte Rechnungsweg ist lokal belegt.** Die Matrixfälle bleiben insgesamt teilbelegt. Die Erhebung aus [Runde 32](admin-list-parity.md) und die Korrekturen bei [Zahlungen und Betriebskostenverträgen](admin-selection-followup.md) bleiben gültig.

## Ausgangslage und Änderungen

| Bereich | Befund | Nachprüfung |
| --- | --- | --- |
| Manuelle Rechnung | Der Webdialog lud je 250 Personen und Vereine. Auch ohne geöffnete Auswahl kamen Namen und E-Mail-Adressen mit der Seite. | Die Personen- und Vereinssuche nutzt die bestehende Verwaltungsroute und den Suchdienst mit 25 Ergebnissen pro Seite. Die Webansicht benötigt keine vorab geladenen Auswahllisten mehr. Die Suche liefert nur die Auswahlspalten und ist mit `private, no-store` gekennzeichnet. |
| Empfängerwechsel | Die Formulare arbeiten mit Person oder Verein. Die bisherige Eingabeprüfung ließ beide IDs gleichzeitig zu und der Benachrichtigungscode bevorzugte dann die Person. | Beim manuellen Anlegen muss genau ein Empfänger angegeben sein. Der Server prüft beide Kanäle. Fehlende optionale Felder und die automatische Nummerierung sind berücksichtigt. Vereinsbeiträge, bereits vorhandene Rechnungen und getrennte Zahlende wurden nicht verändert. |
| Abo-Rechnungen | Web bot 50 Zeilen, Suche und Status. Die App konnte blättern und kannte die beiden Filter nicht. | Web und API nutzen jetzt dieselbe Abfrage auf Nummer, Verwendungszweck, Namen, E-Mail und Verein. Prozent- und Unterstriche werden wörtlich gesucht. Die App stellt die Rechnungsliste bei geänderter Suche oder geändertem Status auf Seite 1. |
| Flutter · Konto und Rechte | Ein abgewiesener Abruf mit HTTP 403 beließ die vorherige Verwaltungsansicht samt Aktionen. Nach dem Wechsel von Konto A zu Konto B war ein verspäteter persönlicher Treffer von A im offenen Suchdialog lesbar. | Flutter trennt die Ansicht nach Sitzung und Nutzer, entfernt die zur vorigen Ansicht gehörenden Dialoge und hält nach einem Fehler keine vorherige Liste als Ersatz vor. Der Test wechselt während einer laufenden Anfrage zu B. Die Verwaltungsverbindung fällt aus. Die verspätete Antwort von A erzeugt weder Treffer noch eine Schreibaktion für B. |
| Flutter · Speichern | Der Rechnungsdialog gab Eingabefelder bereits während der Schließanimation frei. Der Widget-Test meldete `A TextEditingController was used after being disposed`. | Die Verwaltungsdialoge warten auf das Ende der Animation. Der nachträgliche Wechsel von der Person zum Verein übermittelt allein die Vereins-ID. |

Die Plattformrollen bleiben getrennt. Web und API erfordern `billing.manage` zum Anlegen manueller Rechnungen. Bei der Abo-Verwaltung benötigt die entsprechende Webroute `subscriptions.manage`. Die API-Rechnungsübersicht ist nach bisheriger Regel auch für die Zahlungsverwaltung sichtbar. Der administrative Belegabruf erfordert zusätzlich die Abo-Berechtigung. Reine Vertragsleser erhalten keine Abo-Rechnungen. An den Rollen, dem zweiten Faktor, den Routen und der Prüfung der bestehenden Einzelbelege wurde nichts geändert.

## Tatsächlich ausgeführte Prüfungen

### Laravel

PHP 8.4.27 mit PHPUnit 11.5.56 auf Windows, eigener zufälliger Schlüssel, `APP_ENV=testing`, `TEST_TOKEN=qa34invoice`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, leere DB-URL, Sitzungen, Testmail und Cache im Speicher. **30/30 Tests mit 720 Assertions bestanden**. Die beiden veralteten Session-INI-Werte wurden beim PHP-Start gemeldet.

```text
php -d memory_limit=1024M vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --display-skipped tests/Feature/AdminAssignmentLookupTest.php tests/Feature/MobileBackofficeParityTest.php tests/Feature/MobileAdminBackofficeApiTest.php tests/Feature/AdminManagementBoundaryTest.php tests/Feature/AdminInvoiceManagementTest.php tests/Feature/AdminSubscriptionInvoiceSearchTest.php
```

Der erste Lauf der erweiterten [Auswahltests](../../tests/Feature/AdminAssignmentLookupTest.php) zeigte zwei Fehlschläge. Im Nachlauf erreichen Web und API Eintrag 251 auf Seite 11 und per eindeutiger Suche. Fehlende und doppelte Empfänger weist der Server mit einem Validierungsfehler zurück. Die Positivfälle prüfen je eine Meldung an die richtige Person bzw. den Vereinseigentümer. Der [Abo-Suchtest](../../tests/Feature/AdminSubscriptionInvoiceSearchTest.php) umfasst 52 Rechnungen, 51 offene Treffer, den ältesten Treffer auf Seite 2, eine abweichende Mailadresse, Sonderzeichen und Negativfälle für Berechtigungen und Filter. Der vorhandene API-Belegtest prüft PDF-Signatur, Mindestgröße, Cache-Verbot und den verweigerten Abruf ohne Abo-Recht.

### Edge mit lokalem Laravel

Getrennter Vite-Build und isolierte Laravel-Instanz mit SQLite unter `tmp/qa15-family` auf `127.0.0.1:44917`. Die temporäre Playwright-Prüfung `invoices34-local.spec.mjs` verwendet lokale Testrollen, zweiten Faktor, Passwortbestätigung, simulierte Mail und gesperrte externe Ziele. **3/3 im erweiterten Nachlauf bestanden** auf Desktop 1440 × 900, Tablet 768 × 1024 und Smartphone 390 × 844.

1. Unter `/admin/subscription-invoices` mit eigener Nummernserie und Status „Offen“ auf 51 Treffer eingrenzen und die zweite Seite öffnen. Über einen Verwendungszweck mit Prozentzeichen auf genau einen Treffer filtern. Den dortigen Download direkt anklicken. Dateiname und Größe des Einzelbelegs prüfen.
2. Unter `/admin/invoices` ein Formular öffnen. Die Antwort der Personensuche zurückhalten, zu Verein wechseln, dann die Antwort freigeben. Die ausgewählte Person darf nicht erscheinen. Einen hinter 250 weiteren Vereinen liegenden Verein suchen, Rechnung anlegen und die gespeicherten IDs in der isolierten Testdatenbank vergleichen.
3. Neue Rechnung, Personenliste auf Seite 2, eindeutige Person hinter 250 früheren Einträgen finden. Zu Verein wechseln und prüfen, dass der Personenhinweis verschwunden und Speichern gesperrt ist. Erneut Person wählen und die Rechnung ausschließlich für dieses Konto speichern. Abbrechen und Wiederöffnen einer weiteren Suche ohne übernommenen Empfänger prüfen.
4. Über das Kontomenü abmelden und im Browser zurückgehen. Eine zweite, nicht berechtigte Person anmelden, den Suchzugriff mit HTTP 403 und die fehlende Rechnungsnummer im Direktaufruf prüfen. Auf den geprüften Formular- und Listenansichten wurde die horizontale Seitenbreite kontrolliert.

### Flutter

Lokales Flutter-SDK, synthetischer Transport ohne Gerät und ohne echten Anbieter. **14/14 Tests sowie 3/3 bestehende Backoffice-Fälle** einschließlich großer Schrift und arabischer Leserichtung. Die Analyse von vier Dateien war ohne Befund. Der bestehende Test für die Zahlungsbestätigung wählt sein Dropdown jetzt innerhalb des geöffneten Dialogs, weil auf der Seite zusätzlich der Rechnungsstatusfilter steht.

```text
flutter test --no-pub --concurrency=1 --reporter=expanded test/admin_assignment_lookup_test.dart test/admin_subscription_invoice_payment_test.dart test/native_admin_parity_test.dart
flutter test --no-pub --concurrency=1 --reporter=expanded test/widget_test.dart --plain-name "admin backoffice"
flutter analyze --no-pub lib/screens/admin_backoffice_screen.dart test/admin_assignment_lookup_test.dart test/native_admin_parity_test.dart lib/core/airmius_api_client.dart
```

## Verbleibende Grenzen

- Der gemeinsame Rechnungseingang normalisiert weiterhin alle vier Quellen vor der Seitenteilung. Die Listenobergrenze der Auswahldialoge ist behoben. Es gab keinen Lasttest mit produktiven Datenmengen.
- Die älteren Zusammenfassungsfelder `users` und `clubs` im API-Dashboard bleiben für alte Clients auf 250 begrenzt. Die aktuellen Auswahldialoge verwenden die separate Suche. Die acht nächsten Vertragsfristen sind eine Vorschau. Die Vertragsliste hat getrennte Seiten mit je 20 Einträgen. Im geprüften Rechnungsweg gibt es Einzelbelege und keinen gemeinsamen Listenexport.
- Kein echter Zahlungs- oder Mailversand, kein Gerät, kein nativer Dateidialog, kein Vergleich sämtlicher PDF-Inhalte. Der Verbindungsabbruch war eine simulierte Zeitüberschreitung der Backoffice-Abfrage nach erfolgreichem Kontowechsel. Im Web wurde der Rückweg nach Abmeldung mit Netzverbindung geprüft. Geräteweite Offline-Speicherung, unabhängige Tabs und weitere Arbeitsbereiche bleiben offen.
