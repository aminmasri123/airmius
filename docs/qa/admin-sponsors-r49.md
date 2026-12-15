# Sponsorenverwaltung, Vereinsauswahl und Partnerschaftsanfragen

**15.12.2026 · Runde 49 · T33-21**

Die drei Zeilen zu [`/admin/sponsors` aus Runde 45](admin-lists-r45.md) wurden mit je 101 Sponsoren, gleichnamigen Vereinen und offenen Partnerschaftsanfragen je Datensatz geprüft. Der jeweils älteste Sponsor und die älteste Anfrage liegen auf der fünften Seite. Bei den Vereinen liegt dort die höchste ID. Die Tests erzeugen nur synthetische Konten und Verträge.

## Korrekturen

- Im Web verlor man beim Speichern oder Abbrechen die Seiten und Suchbegriffe beider Listen. Der Editor übernimmt jetzt die aktiven Filter einschließlich Bereich und Seiten, auch beim Nachladen der Vereinsauswahl. Der Server übernimmt ausschließlich die zulässigen Parameter und kein fremdes Rücksprungziel. Nach der Entscheidung zur letzten Anfrage auf Seite 5 fällt nur diese Liste auf die letzte belegte Seite zurück.
- Identische Vereinsnamen waren für die Auswahl nicht unterscheidbar. Beide Oberflächen zeigen die Vereins-ID zusätzlich zum Namen. Die Eingabe `#101` sucht die ID 101 exakt innerhalb der bereits berechtigten Vereine. Die vorhandene Namenssuche und die Reihenfolge nach Name und ID bleiben erhalten.
- In der Webansicht fehlten Vertragsversion, Budget und Fristen aus der App. Die Anfragen zeigen diese Felder jetzt bei vorhandenen Werten. „Vertragsversion“ bezeichnet den Wert der Partnerschaft. Die Datei eines Sponsors ist ein eigener, geschützter Download im Editor. Eine Partnerschaftsanfrage erhält dadurch keinen Zugriff auf diese Datei.
- Beim Dateidownload verwendete Flutter den alten Namen aus der Liste und akzeptierte eine HTTP-200-Antwort ohne Dateikennzeichnung. Die App verwendet jetzt den Namen des aktuellen Anhangs, prüft die Antwort, folgt keinen Weiterleitungen und prüft vor der Übergabe an den Dateidialog die Sitzung. Der Editor lädt beim Rückweg die Tabelle neu, auch nach Abbruch und verweigerter Änderung.

## Ablauf und Ergebnisse

**Web mit Laravel.** Im Prüfbaum `r41-web`, isoliert unter `tmp/qa49sponsors` auf `127.0.0.1:45249`, liefen temporäre Edge-Tests mit gesperrten Fremdressourcen, lokalem Vite-Build, SQLite und simuliertem Mailversand. **3/3 bestanden**, 320 × 640, 768 × 1024 und 1440 × 900.

1. Im Bereich Verein beide Listen gefiltert auf Seite 4 öffnen und unabhängig auf Seite 5 wechseln. Am selben Sponsor die Vertragsversion der Anfrage prüfen, den Editor öffnen, abbrechen und die unveränderten Seiten und Filter prüfen.
2. Im Editor nach dem Testschlüssel suchen. Fünf Seiten identischer Vereinsnamen durchlaufen, den letzten anhand der ID auswählen und auf Seite 4 zurückwechseln. Die Auswahl bleibt erhalten. Die exakte ID-Suche liefert einen Treffer.
3. Nacheinander zwei unterschiedliche PDF-Testdateien speichern und die tatsächlichen Edge-Downloads nach erneutem Öffnen anhand der Dateinamen und des Inhalts vergleichen. Die ID des zugeordneten Vereins stimmt nach jedem Speichern.
4. Zum ältesten Angebot „Ablehnen“ wählen. 2001 Basketball-Emoji führen zu einer sichtbaren Fehlermeldung. Die Eingabe bleibt erhalten. Auf „Später 🏀“ korrigieren, versenden und die übrigen 100 Anfragen auf vier Seiten prüfen. Der Sponsor ist weiter erreichbar. Beim Entzug von `system.manage` verweigert der Server der bisherigen Sitzung den Editor und den direkten Download mit 403.

**Laravel.** PHP 8.4.27 mit eigenem Testtoken, SQLite `:memory:`, Fake Storage, deaktivierten Fremdaufrufen und simulierten Benachrichtigungen im neuen Test. **19 Tests, 357 Assertions bestanden**, darin zwei neue Fälle. Ein ungültiger Ersatz lässt die vorhandene Datei bestehen. Erst ein erfolgreicher Austausch entfernt die Altdatei. Web und API liefern dieselben neuen Bytes mit `no-store`. Erneute Entscheidung zur gleichen Anfrage ergibt 409. Berechtigungsentzug verhindert Lesen, Änderung und Entscheidung.

```sh
php vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/AdminSponsorNavigationTest.php tests/Feature/SponsorManagementPaginationTest.php tests/Feature/SponsorContractFileTest.php tests/Feature/SponsorPartnershipResponseTest.php tests/Feature/MobileEditorialSponsorApiTest.php
```

**Flutter.** In separater Kopie mit lokalem Paketcache **5/5 bestanden**, Analyse ohne Hinweise. Der 320 Pixel breite Widget-Test verwendet simulierte Antworten und prüft insbesondere die Auswahl bei doppeltem Namen und den verweigerten Schreibversuch auf der zweiten Sponsorenseite. Die bisherigen Tests durchlaufen 21 Sponsoren- und fünf Anfrageseiten. Die Dateitests prüfen auch UTF-8-Namen und verweigerte Antworten.

```sh
dart analyze lib/screens/sponsor_management_screen.dart lib/core/sponsor_contract_client.dart test/admin_sponsor_navigation_test.dart
flutter test --no-pub --concurrency=1 test/admin_sponsor_navigation_test.dart test/sponsor_management_pagination_test.dart test/sponsor_contract_client_test.dart
```

**Flutter gegen Laravel.** Beide zusätzlichen Tests im temporären Aufbau bestanden. Die App-Oberfläche mit 320 × 680 Pixeln öffnete den Treffer auf der fünften Anfrageseite, zeigte die Version v3 und kehrte zur Liste zurück. Nach separater Sponsorensuche und vier Seitenwechseln wurde der letzte Verein über seine ID ausgewählt und gespeichert. Danach standen beide Pager auf 5/5. Der zweite Test prüfte denselben Ablauf auf Transportebene einschließlich der Dateien. Die Anmeldung erfolgt erst nach Prüfung der Loopback-Adresse und der Antwortkennung `isolated-sqlite`. Geprüft wurden dieselben IDs auf den drei fünften Seiten, exakte Vereinswahl, zwei Multipart-Uploads einschließlich „Süd-2.pdf“, die anschließenden Namen und Bytes, die Antwort auf die späte Anfrage, die neue letzte Seite und nach Rechteentzug 403 bei Dateizugriff und Vereinsauswahl.

**Grenzen.** Der native Dateiauswahl- und Speicherdialog auf Android/iOS und das Öffnen des Inhalts in einem PDF-Anzeiger wurden nicht ausgeführt. Die Testdateien dienten zum Bytevergleich. Die verbundenen Läufe sind temporär, die PHP- und Flutter-Regressionen dauerhaft. Die vorhandenen Rollenregeln bleiben unverändert. Die API hat zusätzlich vereinsbezogene Berechtigungen und berücksichtigt `finance.edit` für globalen Zugriff. Diese Kontexte sind nicht pauschal mit dem globalen Web-Einstieg gleichgesetzt. Keine Antragsprüfung, Kontoänderung an echten Konten oder externe Zustellung.
