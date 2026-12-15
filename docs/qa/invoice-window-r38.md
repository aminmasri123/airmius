# T33-13, T33-21 und T36-11 · Rechnungseingang in Web und App

Am 15.12.2026 unter Windows mit PHP 8.4.27, PHPUnit 11.5.56, Laravel, SQLite, Edge und Flutter. Getrennte lokale Konten und Testdaten. Kein Versand, kein Geldfluss, keine Änderung auf Hostinger.

## Was bisher schiefging

* Die erste Seite lud im Web bei 2.000 Belegen alle 2.000 Rechnungsmodelle. Im App-Abruf waren es 2.050, einschließlich 50 separat angezeigter Abo-Rechnungen. Beide zeigten 25 Zeilen aus der Gesamtliste.
* Ein bezahltes Outfit-Abo ohne explizite Referenz konnte zweimal erscheinen. Der Rechnungsgenerator baut die Nummer aus Jahr und mindestens sechs Stellen der Abo-ID auf. Der bisherige Vergleich nutzte ersatzweise die übersetzte Anzeige. Auch eine Suche nur in der aktuellen Kontosprache erwies sich als unzureichend. Die Zusatzprobe mit englischem Altbeleg unter deutschem Konto ergab zunächst sechs statt fünf.
* Ein Mischbestand mit 12,34 EUR und 1,03 USD wurde als 13,37 EUR zusammengefasst. Jetzt stehen beide Währungen getrennt. Stornierte beziehungsweise erstattete Bestellungen erhöhen die Einnahmen nicht.

## Umsetzung und Gegenproben

[AdminInvoiceIndex](../../app/Services/AdminInvoiceIndex.php) verbindet die vier Quellen mit `UNION ALL`. Eine gruppierte Abfrage liefert Zähler und Beträge. Die Seitenabfrage gibt lediglich Schlüssel zurück. Das Web und die API verwenden denselben Abruf in einer Transaktion. Bei identischen Zeitstempeln bestimmen Quelle und ID eine feste Reihenfolge. Die Abfragen müssen weiterhin den Bestand berücksichtigen. Keine Zusage konstanter Datenbanklaufzeit. Der Abgleich für Outfit-Rechnungen berücksichtigt die erzeugte Nummer, explizite Referenzen und Altbezeichnungen in DE, EN, FR und AR. Die Prüfung umfasst die Referenz 0, Groß- und Kleinschreibung und eine siebenstellige ID.

Der aktuelle Flutter-Client fordert die Übersicht mit `include_directory=0` an. Konten und Vereine werden bei Bedarf über die vorhandene Suche geladen. Der Vertrag für ältere Versionen mit den bisherigen Verzeichnislisten bleibt erhalten. Der Test prüft leere Verzeichnisse für den neuen Abruf, die gezielte Suche und die Kompatibilität des älteren Abrufs. Er prüft außerdem leere Listen, gleiche Zeitstempel über neun Seiten mit 204 Belegen, die Entfernung der letzten vier Testbelege, einen Aufruf hinter der letzten Seite und die Summen.

## Lokale Laufzeit

[Messung](../../tests/Feature/AdminInvoiceWindowTest.php) mit [500 Belegen je Quelle](../../tests/Fixtures/AdminInvoiceWindow.php), 80 Seiten und je einem Aufwärmabruf. Je Oberfläche 20 aufeinanderfolgende Messungen abwechselnd auf Seite 1 und 80. Das 95. Perzentil ist der 19. Wert der aufsteigend sortierten Stichprobe. Die Stoppuhr umfasst den internen Laravel-Testaufruf und das Lesen der Antwort. Das Datenbankprotokoll ist eingeschaltet. Die Basismessung stammt vom Stand vor dem Umbau in diesem Arbeitsbaum, die Abschlussmessung umfasst auch den mehrsprachigen Abgleich.

| Messwert | Web vorher | Web nachher | API vorher | API nachher |
| --- | ---: | ---: | ---: | ---: |
| Median in ms | 308,85 | 50,59 | 252,31 | 17,52 |
| 95. Perzentil in ms | 343,25 | 58,13 | 274,64 | 24,38 |
| Datenbank, 95. Perzentil in ms | 14,91 | 7,48 | 9,63 | 4,60 |
| Abfragen maximal | 61 | 57 | 25 | 19 |
| Gelesene Modelle der vier Quellen maximal | 2.000 | 25 | 2.050 | 75 |
| Listenanteil in Byte maximal | 14.312 | 14.282 | 15.232 | 15.173 |

Frühere Zwischenläufe lieferten 87,67 und 35,71 ms sowie 72,01 und 23,22 ms im 95. Perzentil. Lokale Zeiten schwanken. Belastbar ist hier vor allem die Anzahl geladener Modelle. Die Messprobe läuft mit `QA_INVOICE_METRICS=1` und dem nachstehenden Befehl ausschließlich in der lokalen Testkonfiguration mit SQLite im Arbeitsspeicher. Ohne die Variable kontrolliert der reguläre Lauf die Modellobergrenzen mit 200 Belegen. Bei der Vorbereitung wurde der falsche Feldname `locale` im Testaufbau durch `language` ersetzt. Der ursprüngliche Teststand zeigte danach fünf fehlgeschlagene Prüfungen. Die gemeinsame Abschlussprobe bestand mit 36 Tests und 900 Assertions.

```text
php -d memory_limit=1024M vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/AdminInvoiceWindowTest.php tests/Feature/MobileBackofficeParityTest.php tests/Feature/AdminInvoiceManagementTest.php tests/Feature/AdminSubscriptionInvoiceSearchTest.php tests/Feature/MailDeliveryListParityTest.php tests/Feature/MailCenterControllerTest.php tests/Feature/MobileAdminMailApiTest.php
```

## Verbundener Lauf

Zwei frühe Testserver verwendeten denselben lokalen Port. Der getrennte Nachlauf bestand. Die beiden Profile haben jetzt verschiedene SQLite-Dateien, Sitzungen, Testverzeichnisse und Ports. Vor der Anmeldung prüfen Browser und Flutter die Kennung der Testinstanz. [Rechnungen](../../tests/Browser/admin-invoice-window-live.spec.mjs) laufen auf 44938 und [Mailcenter](admin-mail-r38.md) auf 45183. Die sechs Prüfungen bestanden auch bei gleichzeitigem Start der beiden Profile. Innerhalb jedes Profils laufen die drei Breiten nacheinander. Die abschließenden Wiederholungen nach den letzten PHP-Änderungen bestanden ebenfalls.

* Edge öffnete bei 1.440 × 900, 768 × 1.024 und 390 × 844 die erste, zweite und letzte Seite und ging wieder zur ersten. Sichtbar wurden nacheinander INV-499, SUB-374 und COM-499, OUT-25 und erneut INV-499. Die vorigen Treffer verschwanden, das Dokument blieb innerhalb der Fensterbreite. Im letzten Durchlauf lagen zwischen Aufruf und sichtbarer erster Referenz 1.181 bis 1.394 ms. Nach einem Klick vergingen 378 bis 949 ms. Diese Zeiten umfassen den Browser und den lokalen Entwicklungsserver.
* Der Desktopfall startet zusätzlich einen [Flutter-Test](../../mobile/airmius_mobile/test_qa/admin_subscription_lists_bridge_test.dart) mit separater Anmeldung. Das Widget bei 390 Pixeln wechselt von der ersten zur zweiten Seite und zurück. Die Seite 80 prüft der API-Client direkt.

Zur Wiederholung aus einem frischen lokalen Testverzeichnis mit PHP im Suchpfad und eingerichtetem Flutter-SDK einschließlich `FLUTTER_ROOT`. Für die Rechnungen einmalig folgende Schritte ausführen. Für Mail das Profil und den Ausgabepfad auf `mail-lists` ändern und `seed-plans` weglassen. Pro Prozess genau eine der beiden Variablen `AIRMIUS_QA_INVOICE_WINDOW` oder `AIRMIUS_QA_MAIL_LISTS` auf 1 setzen. Für einen zweiten Rechnungsdurchlauf mit demselben Bestand `QA_LISTS_WEB_CODE_OFFSET=4` setzen, da die synthetischen Zweitfaktorcodes einmalig sind.

```text
node scripts/browser-qa.mjs --invoices setup
node scripts/browser-qa.mjs --invoices seed-plans
node --max-old-space-size=6144 node_modules/vite/bin/vite.js build --mode browser-qa --outDir tmp/browser-qa-invoices/public/browser-qa-build
node node_modules/@playwright/test/cli.js test -c playwright.admin-lists.config.mjs --max-failures=1
```

T33-21 und T36-11 bleiben teilbelegt. Die lokalen Abläufe prüfen weder alle Verwaltungsaktionen noch gleichzeitige Kundenzugriffe, echte Mobilgeräte, MariaDB auf Hostinger oder die im Betrieb vorgesehenen Messzeiträume.
