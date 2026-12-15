# Modul 07 · Marktplatz und E-Commerce

## 15.12.2026 · Runde 47 · Versandkosten

Mit weltweiter Regel ohne Freigrenze kostet der Versand nach Frankreich auch nach einer Namensänderung 4,90 EUR. Bei einer expliziten Grenze von null sind es 0 EUR. Die [Handelstests](runde-47.md) ergänzen die Prüfungen für unabhängige Filter, die letzte Seite und bereits gekaufte Zusatzangebote.

## 15.12.2026 · Runde 46 · Anbieter und Umsätze

[Anbieterprofile](commerce-locations-r46.md) trennen persönliche und vereinsbezogene Zuordnungen, auch in öffentlichen Produktkarten. [OSS](runde-46.md) fasst abgeschlossene Bestellungen mit Steuerland je Währung zusammen.

## 15.12.2026 · Runde 44 · Nachprüfung

[Kasse](runde-44.md) mit vollständiger Adressprüfung in Flutter und Schutz vor parallelen Änderungen im Web.

## 15.12.2026 · Runde 43 · Verkäufer und Audit

[Die Berichte](admin-market-r43.md) sind in Web und App getrennt durchsuchbar. Die Stichprobe mit 101 Einträgen pro Liste erreichte Seite sechs. Der Bericht erfordert `subscriptions.manage`. Bei der Prüfung der letzten Einträge blieben Versand- und Zahlungsdetails aus den Antwortdaten ausgeschlossen.

## 15.12.2026 · Runde 42 · Produktimport und Seitenwechsel

[Webimport und native Produktliste](product-import-r42.md) für 107 Artikel unter demselben Testkonto geprüft. Eine verspätete Benachrichtigung kann beim geprüften Wechsel die Adresse nicht mehr auf die frühere Seite zurücksetzen.

## 15.12.2026 · Runde 39 · Zusätzliche Prüfungen

Die Webliste der Auszahlungen begrenzt Bankdaten auf zulässige offene Prüfungen und genau verknüpfte vorbereitete Positionen. [Prüfung des Auszahlungsindex](payout-visibility-r39.md).

## 15.12.2026 · Runde 34 · Teamsammelbestellungen

Die [Detailprüfung](bulk-orders-r34.md) deckt Berechtigungen, Zeitfenster, vereinsspezifische Auswahl, Position und Lieferantenexport ab.

## 15.12.2026 · Runde 33 · Nachprüfung

In der [Sammelbestellung](team-choices-followup.md) wurden der verzögerte Vereinswechsel und das Absenden mit Team 51 und dem Produkt des gewählten Vereins gegen einen Testtransport geprüft.

## 15.12.2026 · Runde 28 · Rechnung und Gutschrift

[Bestellverlauf und Rechenbeispiele](commerce-documents-and-rules.md) dokumentiert T30-09 und T33-14. Zwei Käufer mit bezahlten Bestellungen sehen nur ihre eigenen Belege. Der mehrseitige Beleg enthält alle 18 Testpositionen. Die zugehörige Teilgutschrift umfasst nur die zurückgesandte Ware. Web und App-API liefern identische Dateien. Die App prüft die Antwort vor der Dateiauswahl erneut. Der Systemdialog zum Speichern ist auf einem physischen Gerät noch zu prüfen.

## 15.12.2026 · Runde 27 · Bestellungen und Auszahlung

Der [Admin-Vergleich](admin-commerce-handoff.md) deckt Produktarchivierung, Bestellverbuchung, Gutscheinerstellung sowie inaktive Versand- und Steuerregeln ab. Die Prüfung der Einlösung sowie aktiver Regeln im Warenkorb steht noch aus. Wiederholte Auszahlungen und Teilrückerstattungen wurden auf Betrag und Anzahl der Prüfprotokolleinträge kontrolliert.

## 15.12.2026 · Runde 25 · Gleichzeitiger Kauf des letzten Stücks

T30-14 ist im isolierten MariaDB-Test bestanden. `tests/Fixtures/market_last_unit_mariadb.php` setzt ein frisch migriertes, leeres lokales Prüfschema `airmius_qa_race` voraus. Nur mit `APP_ENV=testing`, Treiber `mysql`, Loopback und separatem Testport sowie simulierter Mail ausführen. Die Probe schreibt synthetische Bestellungen. Für eine Wiederholung ein neues Prüfschema verwenden.

Pro Runde warten zwei getrennte Laravel-Prozesse auf dieselbe Sperre am letzten Stück. Erst nach Beobachtung beider wartenden Transaktionen wird die Sperre freigegeben. Dreimal antwortete der Server mit 201 und 422. Je Produkt blieb eine Bestellung zur Überweisung, ein physisch vorhandenes und reserviertes Stück und kein weiteres verkäufliches Stück. Keine reale Zahlung und kein Lasttest mit mehreren Anwendungsservern.

## Nachprüfung am 14.12.2026 · Runde 20

Lokaler Arbeitsstand `chat-upload-hotfix` unter Windows. Sieben zusammenhängende Abläufe in `tests/Browser/market-live.spec.mjs`, jeweils in Edge mit 1440 × 900, 768 × 1024 und 390 × 844. **21 von 21 Kombinationen bestanden.** Die Suite nutzt `seed-market` aus `tests/Fixtures/browser_qa_market.php` und getrennte Browserkontexte für zwei Käufer, Gast, Anbieter, Bewerber, Vereinsleitung und Verwaltung mit zweitem Faktor. Die Fälle kombinieren Formularbedienung und authentifizierte HTTP-Aufrufe der App-API innerhalb der jeweiligen Sitzung. Alle Konten, Adressen, Zahlungsreferenzen und Verkäufe sind synthetisch. Der Browser lässt nur die eigene lokale Adresse zu.

### Befunde und Nachweise

| Fall | Geprüfter Ablauf und Ergebnis |
| --- | --- |
| T30-01 | Suche im Web, Produkt öffnen, Preis 14 EUR und Bestand 1 über API prüfen, zum Anbieterprofil wechseln. Entwurf fehlt in der Suche, öffentlicher Direktabruf liefert 404. Varianten, Länder und Filter zusätzlich in den PHP-Tests. |
| T30-02 | Wunschliste über die Produktoberfläche setzen und entfernen. Ein zweites Konto sieht keinen Eintrag. Bewertung vor dem Kauf per API mit 403 abgewiesen, nach Zahlung eine verifizierte Fünf-Sterne-Bewertung. |
| T30-03 | Ball im Web und zwei weitere Artikel über API hinzufügen. Dritten Artikel entfernen, Menge 1 → 2 → 1, neu laden. Zwei Positionen und Warenwert 50 EUR bleiben korrekt. |
| T30-04 | Das bisher fehlende Gutscheinfeld im Warenkorb prüft den Code auf dem Server. Ungültig ergibt 422 und sperrt den Kauf. Gültiger Code in Kleinbuchstaben ergibt 4 EUR Rabatt. Steuer, Versand und Endbetrag stimmen zwischen Angebot und Bestellung überein. Preiswechsel und erneute Zustimmung zusätzlich im Komponententest. |
| T30-05 | Deutsche Lieferadresse und Zustimmung im Web, Überweisung mit genau einer Bestellung. Endbetrag und Lieferort stimmen, nach Freigabe ist die Rechnung verfügbar. |
| T30-06 | Offene Überweisung vor Zahlung storniert und erneuter Kauf möglich. Der API-Test simuliert den Wechsel einer offenen Stripe-Zahlung zur Überweisung mit lokalen Testantworten. Die externe Abbruchseite und Rückkehr in eine installierte App bleiben offen. |
| T30-07 | Bankdaten, Testempfänger und Zahlungsreferenz sichtbar. Erst nach Freigabe durch die Verwaltung wechselt der Status von `awaiting_transfer` auf `completed`. Wiederholte Buchung und Webhooks zusätzlich im PHP-Test. |
| T30-08 | Gast füllt Lieferadresse, Namen und E-Mail aus, bestätigt die Bestellung und öffnet den Statuslink ohne Anmeldung. Richtiger Zugang liefert 200. Falscher Zugang liefert im Web 403, in der öffentlichen API 404. |
| T30-09 | Bestellliste des zweiten Käufers leer, fremder API-Abruf 404. Käufer erhält Rechnung und Gutschrift mit PDF-Signatur, Fremdkonto für beide 403. |
| T30-10 | Storno vor Zahlung, Problembericht per PHP-API-Test und positionsgenaue Rückgabe überprüft. Web und Gastformular senden jetzt Artikel und Menge. Mehrdeutige oder fremde IDs, Übermenge sowie Doppelantrag scheitern mit 422. Ein Altclient darf bei einer einzigen zulässigen Position die ID weglassen. Bei zwei Rückgabefristen von sieben und vierzehn Tagen bleibt am 14. Tag genau eine Position zulässig. Am 15. Tag ist keine mehr zulässig. Zwei Teilrückgaben ergeben zusammen genau 4001 Cent. Teilgutschrift sperrt Storno auch bei offenem Versand. |
| T30-11 | Im Web privater Shop-Antrag mit fünf Bestätigungen. Im Status `pending` ist die Produktanlage gesperrt. Freigabe ohne geprüftes Auszahlungsprofil abgewiesen, anschließend genehmigt und Verkauf möglich. |
| T30-12 | Anbieterprofil und Abholstandort über Formulare speichern. Nach Umbenennung sieht ein anderer Käufer den aktualisierten öffentlichen Standort. Löschen durch diesen Käufer ergibt 403. |
| T30-13 | Produkt über Anbieter-API angelegt. Ablehnung ohne Begründung abgewiesen. Mit Begründung im Web für Anbieter sichtbar. Produkt nach Ablehnung und während erneuter Prüfung öffentlich 404, nach Freigabe im Web erreichbar. |
| T30-14 | Zwei gleichzeitig gestartete Kaufaufrufe für das letzte Stück ergaben zunächst zweimal 201. Direktbestand ohne Lagerzeile berücksichtigt nun offene Reservierungen. Ergebnis 201 und 422, genau eine Bestellung. Storno gibt die Einheit frei. PHP prüft Bestand 0, unverwalteten Bestand, alte Lagerzuordnung, wiederholte Aktivierung und einmalige Rückbuchung nach bezahltem Kauf vor Versand. |
| T30-15 | Das aktive Webformular und Flutter hatten keine Eingabe für alle nötigen Steuerangaben und Bestätigungen. Das Web nutzt jetzt das vorhandene übersetzte Auszahlungsformular. Beide Oberflächen verlangen aktive Bestätigungen. Vor Profilfreigabe keine Auszahlung. Für eine seit 18 Tagen zugestellte Bestellung bleiben aus 32 EUR nach 3,20 EUR Provision genau 28,80 EUR. Zweitantrag und doppelte Bezahlbestätigung ergeben 422. |
| T30-16 | Vereinsleitung erzeugt den Auftrag per API. Teammitglied speichert über Web zwei Trikots mit Größe M, Name und Nummer. Stückpreis 49,99 EUR, Zuschuss 10 EUR, Eigenanteil 39,99 EUR. Geschützter Lieferantenexport enthält eine passende Zeile, das Mitglied erhält 403. |
| T30-17 | Website-Entwurf per API anlegen und über die Projektseite absenden. Status wechselt von `draft` auf `new`, genau eine eigene Anfrage und keine Bestellung. |
| T37-15 | Käufer bezahlt lokal, meldet Retoure und sieht die Antwort. Verwaltung genehmigt und erstattet die ausgewählte Position. Die wiederholte Bestätigung erhöht den Erstattungsbetrag nicht. Rechnung und Gutschrift sind abrufbar. |
| T48-05 | Zwei getrennte Lieferungen mit QA111 und QA222 über die Versandformulare. Die Rückgabe der zweiten Position enthält ausschließlich deren ID, Menge, Grund und Positionsbetrag. Der Support prüft sie über die API. Antwort und Status sind im Käuferkonto sichtbar, die erste Position bleibt unverändert. |

### Ausführung und Grenzen

- Eigener Vite-Build unter `tmp/qa15-learning`, Laravel auf `127.0.0.1:44916`, getrennte SQLite und Array-Mailer. Aufruf `node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/market.config.cjs tests/Browser/market-live.spec.mjs` in Teilläufen nach Testnamen. Lokale Screenshots in den Ergebnissen zu `marketC3`, `marketB2`, `marketD2` und `marketE2`. Nach Trennung des historischen Auszahlungsartikels vom aktuellen Verkauf bestand der Ablauf Warenkorb bis Teilretoure erneut auf allen drei Breiten in `marketFinal`. Zusätzlich `PLAYWRIGHT_CHANNEL=msedge node --test tests/Browser/commerce-quote-review.cjs` bestanden, dort 1440, 768 und 360 Pixel.
- PHP 8.4.27 mit PHPUnit 11.5.56, `APP_ENV=testing`, SQLite `:memory:`, Array-Mailer, `--do-not-cache-result`. **124 Tests und 2011 Assertions bestanden**. Dateien unter `tests/Feature` mit Endung `Test.php` zu MarketplaceReturnSelection, MobileCommerceBuyerApi, MarketplaceLogistics, MobileCommerceSellerApi, CommerceCartQuoteReview, GuestMobileMarketplace, CommerceRefundReconciliation, MarketplaceTrustApi, MarketplaceCatalogFilters, TeamBulkOrderApi, MarketplacePayoutService, CheckoutIdempotencySecurity, ProviderWebhookAndBankIdempotency, MobileCommerceProductVariants, MarketplaceProductSubmission, PublicMarketplace, RevenueTrustWorkflow, CommerceLocalizationContract, CommerceClubPermission, MobileAdminCommerceParityApi und LearningOrderAccess. Die lokale PHP-Konfiguration meldet beim Start zwei veraltete Session-Einstellungen.
- Zentrale Flutter-Läufe unter `mobile/airmius_mobile`. Zehn Marktplatz- und Commerce-Testdateien vor den Anpassungen mit 41 bestandenen Tests. Danach fünf Tests in `test/marketplace_shipments_test.dart` und `test/guest_marketplace_test.dart` sowie der neue Test `test/commerce_payout_profile_test.dart` bestanden. Analyse der angepassten App-Dateien sauber.
- Der lokale PHP-Server verarbeitet die gleichzeitig gestarteten Anfragen nacheinander. Parallele Transaktionen auf einer produktionsgleichen Datenbank bleiben offen. Keine externen Zahlungsdienste, tatsächlichen Geldbewegungen, Versanddienste, E-Mail-Zustellung oder realen Geräte. Die PDFs wurden auf Zugriff, Belegnummer und Dateisignatur geprüft. Vollständige Inhaltsprüfung der Dokumente, sämtliche Steuer- und Versandkombinationen sowie Geräte- und Sprachvarianten sind nicht abgedeckt.

## Nachprüfung am 14.12.2026 · Runde 5

T30-10 und T41-05. Bei Kursbestellungen konnte bereits das Stornieren einer offenen Überweisung den Zugang aus einem vorherigen Kauf entziehen. Käufer, Verwaltung und Erstattungsdienst prüfen nun den bisherigen Bestellstatus und weitere abgeschlossene Einzel- und Warenkorbkäufe desselben Kontos für denselben Kurs. Acht Fälle in LearningOrderAccessTest reproduzierten das Problem und prüfen auch den Entzug nach dem letzten gültigen Kauf. Die Abnahme erfasst den Zugriff und einen Testbeleg. Der vollständige Retourenvorgang im Browser, reale Zahlungsanbieter und konkurrierende Datenbanktransaktionen bleiben offen. [Testprotokoll](../TEST_RESULTS.md).

**Gemeinsame Nachprüfung am 14.12.2026, Runde 4.** Die CSV-Vorschau für Produkte wurde mit Komma, Tabulator und Semikolon sowie mehrzeiligen Titeln getestet. Der Import gibt das bisherige Escape-Zeichen explizit an. [Testergebnisse](../TEST_RESULTS.md).

14.12.2026 · Windows · isolierter Worktree 1f53 auf c7b9165e1 mit lokalen Änderungen. Synthetische Daten, SQLite im Speicher, Testschlüssel, Array-Mailer und simulierte Zahlungsabläufe. Keine produktiven Aktionen. Die Matrix bleibt ohne pauschale Abnahme.

## Behobene Fehler

1. Bei PUT und PATCH prüfte CommerceCheckoutController::updateCartItem die Menge gegen das Hauptprodukt. Mit einem Stück S und fünf Stück M konnte eine Erhöhung von S auf zwei durchgehen. Die Prüfung verwendet nun den gespeicherten Variantenschlüssel. Der Regressionstest erwartet 422 und unverändert ein Stück.
2. CommerceCartService::quote übersprang ausverkaufte Zeilen. Eine gelöschte Variante konnte sogar den gesamten Abruf mit einem Validierungsfehler beenden. Im Konflikt mit dem Ablauf in [Bestand und Versand](../marketplace-logistics.md) fehlte dadurch der Einstieg zur Korrektur. Solche Positionen bleiben sichtbar und entfernbar, gehen nicht in die Summe ein und sperren den Abschluss. Das gilt auch bei fehlender Freigabe. Die abschließende Prüfung unter Datenbanksperre bleibt bestehen.
3. Cart.vue begrenzte Mengen ohne Bestandsführung auf eins. Der Warenkorb liefert jetzt bei Lagerware die größte einzeln lieferbare Menge je Variante und Zielland nach Reservierungen. Ohne Begrenzung ist der Wert null. Flutter sperrt das Plus an der Grenze.

## Prüfumfang

| Fälle | Lokaler Nachweis und Grenzen |
| --- | --- |
| T30-01–02 | MarketplaceCatalogFiltersTest und MarketplaceTrustApiTest prüfen Suche, Preis, Seitenwechsel, Wunschliste, Käuferbewertung und Freigabe. Flutter prüft auch erneutes Laden nach Fehlern. |
| T30-03–07, T30-09–10 | MobileCommerceBuyerApiTest, MarketplaceLogisticsTest und CommerceRefundReconciliationTest prüfen Besitz, Mengen, Gutschein, Überweisung, gespeicherte Preise, Zahlungswechsel, Probleme, Retoure, Storno und wiederholte Gutschrift. Kein vollständiger externer Abbruchdialog. |
| T30-11–17 | MobileCommerceSellerApiTest, MarketplacePayoutServiceTest und TeamBulkOrderApiTest prüfen Verkäuferrechte, Vereins-Shop, Profil, Standorte, Produktpflege, Teamwear, Auszahlungen, Fristen, Preisbindung, Exportgrenzen und Website-Anfrage. Anbieterbewerbung bis Freigabe offen. |
| T31-07–08 | MobileOutfitSubscriptionApiTest prüft Stil, Abo, Doppelabschluss, Vertragsregeln, Besitz und Lieferproblem. Kein Gerätetest. |
| T36-05 | PaymentWebhookSignatureTest prüft gültige, fehlende, abgelaufene und abgewiesene Signaturen mit lokalen Testdaten. |
| T30-05, T30-08, T36-05 | Gastbestellung ohne Konto, Wiederholung nach Verbrauch des Warenkorbs und doppelte Commerce-Webhooks lokal geprüft. |
| T43-01–02 | RidePricingFlowTest prüft Preisänderung, erneute Zustimmung, Ablehnung und Freigabe über Laravel und Webvertrag. Keine Änderungen am Mitfahrmodul. Exakte Sitzfolge auf Endgeräten offen. |
| T37-15, T48-05 | Einzelne Käufer-, Verkäufer-, Versand- und Erstattungsprüfungen. Durchgängiger Zwei-Positionen-Fall mit getrenntem Tracking, Reklamation, Antwort und Belegabgleich offen. |
| T43-03–06 | Gemeinsamer Bestand DE/FR, Länderpriorität, Variantenpreis, Reservierung, Freigabe, einmaliger Verbrauch und Verkäufergrenze beim manuellen Versand. Exakte Kombination aus zwei Positionen, zwei zu kleinen Lagern und getrennten Trackingständen offen. |
| T34, T35, T46 | Fremde Käufer, Anbieter und Vereine, ungültige Mengen, Tastatur, schmale Displays, große Schrift, Arabisch, Leer- und Fehlerzustände teilweise geprüft. Screenreader, Gerätewechsel, Updates, Offline-Wiederaufnahme, Rechteentzug während Bearbeitung und echte Parallelrennen offen. |

## Wiederholung

PHP 8.4.27 mit PHPUnit 11.5.56, APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL leer. Lokal kopierte Composer-Abhängigkeiten. Je Lauf unter tests/Feature mit php vendor/phpunit/phpunit/phpunit und den genannten Dateien.

- MobileCommerceBuyerApiTest.php und MarketplaceLogisticsTest.php mit --stop-on-error bestanden mit 16 Tests und 155 Assertions.
- `tests/Feature/GuestMobileMarketplaceTest.php tests/Feature/CheckoutIdempotencySecurityTest.php tests/Feature/ProviderWebhookAndBankIdempotencyTest.php tests/Feature/RidePricingFlowTest.php --filter 'guest_|cart_checkout|commerce_webhook_replay|complete_request_approval|pending_passenger|web_uses_same_terms'` bestanden mit 7 Tests und 91 Assertions.
- MobileCommerceSellerApiTest.php TeamBulkOrderApiTest.php MarketplacePayoutServiceTest.php MobileOutfitSubscriptionApiTest.php CommerceRefundReconciliationTest.php MarketplaceTrustApiTest.php MarketplaceCatalogFiltersTest.php PaymentWebhookSignatureTest.php bestanden mit 41 Tests und 409 Assertions. Erster Lauf am 128-MB-Limit abgebrochen, Wiederholung mit php -d memory_limit=256M. PHP meldete veraltete session.sid-Einstellungen.
- Flutter 3.47.8 über das lokale flutter_tools.snapshot mit --no-version-check test --no-pub --concurrency=1 --reporter=expanded test/guest_marketplace_test.dart test/marketplace_filters_test.dart. 13 bestanden. Der Batchstart hing und wurde beendet. Die direkte Offline-Auflösung schrieb die Paketkonfiguration, scheiterte danach am Cache-Eintrag active_roots. Lokal process 5.0.5 und webdriver 3.1.0, Lockfile unverändert wiederhergestellt. Keine native Installation.
- Playwright Chromium mit aus Cart.vue kompiliertem Vue-SFC, lokal vorhandenem CSS, simuliertem Inertia-Kontext, Übersetzungsschlüsseln und Axios-Antworten. Bei 1440, 768 und 360 px (letzteres RTL mit 22 px Grundschrift) gesperrte Kasse geprüft, Entfernen fokussiert und Enter gedrückt, leeren Warenkorb geprüft. Zweiter Durchgang mit simuliertem Fehler, sichtbarer Meldung, erfolgreichem Wiederholen und Mengenänderung auf drei per Tab ohne Bestandsgrenze. Alle sechs Durchläufe bestanden. Kein vollständiger Browserlauf gegen Laravel und keine visuelle Freigabe.

## Zweite Runde am 14.12.2026 · Preisprüfung vor dem Abschluss

**Befund zu T30-03–08, T35, T37-15 und T46.** Auf c7b9165e1 berechnete CommerceCheckoutController::checkoutCart das Angebot bei der Bestellung erneut. Zwischenzeitliche Preisänderungen waren für Käufer vor dem Abschluss nicht erkennbar. Der bisherige Test zum Bestellverlauf prüfte nur bereits gespeicherte Preise.

CommerceCartService liefert einen signierten Prüfwert für die Warenkorbanzeige. Laravel vergleicht ihn nach erneuter Berechnung innerhalb der Bestelltransaktion. Er berücksichtigt die Positionen, Varianten, Mengen, Einzelpreise, Währungen, Versandkosten, Steuer, Gutschein und Gesamtbetrag. Bei Abweichung gibt HTTP 422 den aktuellen Warenkorb mit neuem Prüfwert zurück. Der Abbruch setzt auch die vorläufige Gutscheineinlösung zurück. Fehlende Positionen dürfen keine Teilbestellung auslösen.

Cart.vue und der Commerce-Dialog in Index.vue zeigen die aktualisierten Beträge und setzen die Zustimmung zurück. Flutter hält bereits beim Öffnen an, wenn die Aktualisierung ein anderes Angebot ergibt. Die Kasse zeigt die einzelnen Positionen. Nach einem Konflikt muss der Käufer erneut zustimmen und absenden. Bei unklarem Ausgang bleibt der Wiederholungsschlüssel im geöffneten Formular erhalten. Die Gast-App nutzt weiterhin ihren eigenen Schlüssel. Keine automatische Neubestellung.

### Gezielte Wiederholung auf dem lokalen Änderungsstand

- PHP 8.4.27 mit derselben isolierten Umgebung wie oben. `php -d memory_limit=256M vendor/phpunit/phpunit/phpunit tests/Feature/CommerceCartQuoteReviewTest.php tests/Feature/MobileCommerceBuyerApiTest.php tests/Feature/GuestMobileMarketplaceTest.php tests/Feature/CheckoutIdempotencySecurityTest.php tests/Feature/MarketplaceLogisticsTest.php --filter 'CommerceCartQuoteReviewTest|cart|checkout|guest_can_browse|saved_prices'` bestand mit **18 Tests und 187 Assertions**. Vier neue Fälle prüfen Erhöhung mit einmaligem Gutschein und Wiederholung, gegenläufige Einzelpreise bei identischem Gesamtbetrag, Versand von 500 auf 750 Cent ohne Reservierung sowie einen günstigeren Gastkauf. Die Wiederholung nach weiterer Preisänderung lieferte die einzige bereits angelegte Bestellung zurück.
- `node --test tests/Browser/commerce-quote-review.cjs` bestand in Chromium mit 1440, 768 und 360 px. Lokale Vue-Komponente Cart.vue und echtes Checkout-Hilfsmodul mit simulierten Inertia- und Axios-Schnittstellen. Enter, HTTP 422, neuer Betrag, gesperrte Wiederholung ohne Zustimmung, HTTP 503 und identischer Schlüssel beim erneuten Absenden geprüft. 360 px mit RTL und 22 px Grundschrift. Index.vue wurde kompiliert. Der Test prüft Verhalten ohne vollständiges CSS und ersetzt keinen visuellen Test.
- Flutter 3.47.8 über das lokale flutter_tools.snapshot mit `--no-version-check test --no-pub --concurrency=1 --reporter=expanded test/commerce_quote_review_test.dart test/guest_marketplace_test.dart` bestand mit **5 Tests**. Die neue Simulation prüft die Änderung beim Öffnen von 21 auf 25 Euro und beim Bestellen auf 32 Euro, erneute Zustimmung, Fehler und Wiederholung. Der erste Lauf erwartete deutsche Dezimalzeichen trotz englischer Material-Standardeinstellung. Die Test-App verwendet jetzt die deutsche Material-Lokalisierung.

**Grenzen.** Ältere Clients ohne quote_token behalten die bisherige serverseitige Neuberechnung ohne Preiswarnung. Der Schutz greift mit aktualisierten Clients und Backend. Keine Migration und keine Neuberechnung bestehender Aufträge. Offen sind ein vollständiger Lauf von beiden Web-Einstiegen bis Laravel, native Geräte, echte Parallelität auf der Ziel-Datenbank sowie Wiederaufnahme nach Prozessabbruch. Die Zahlen dieser Runde enthalten Wiederholungen früherer Tests. Keine echten Provider oder Nachrichten.

## Runde 14 · Lager, Versand und Käuferansicht · 14.12.2026

**Stand und Testaufbau.** Zentraler lokaler Arbeitsstand nach Runde 13. Windows, PHP 8.4.27, Node 26.13.1, Playwright mit Edge auf Deutsch und separater Vite-Teilbuild mit App-Layout. Eigene SQLite-Datei unter `tmp/qa14-shop`, Loopback-Port 44907, Array-Mail, synchrone Queue, externes HTTP gesperrt. Das [Testszenario](../../tests/Browser/shop-logistics-live.spec.mjs) verwendet getrennte Anmeldungen für Verkäufer und Käufer sowie eine neue Käufersitzung nach Versand. Testprodukt und Testkäufer stammen aus der [lokalen Testvorbereitung](../../tests/Fixtures/browser_qa_shop.php). Die Lager- und Versandregeln, der Lieferlandwechsel, die Bestellung per Überweisung und der manuelle Versand liefen über die echten Webformulare. Die Warenkorbpositionen wurden über die lokale Käufer-API hinzugefügt. Nur die beiden Positionen des synthetischen Testauftrags wurden lokal als bezahlt bestätigt.

### Befunde und Nachprüfung

Die [Versandbeschreibung](../marketplace-logistics.md) sieht eine Sendung je Position vor. Vor der Korrektur zeigte die Web-Bestellzeile nur den Sammelstatus. Die Kaufhistorie blendete den Paketdienst und die Nummer ohne Tracking-Link aus. In Flutter fehlte die positionsbezogene Anzeige selbst bei vorhandenem Link. Der Browser fand den lokalen Kurier nicht, der Flutter-Test vermisste den Lieferstand „Zugestellt“. Beide Oberflächen zeigen jetzt Dienst, Nummer und Status je Position unabhängig vom Link. Das Webformular übernimmt beim erneuten Bearbeiten den gespeicherten Lieferstand und blockiert unzulässige Rückstufungen.

Bei einer zugestellten und einer noch offenen Position blieb die Gesamtbestellung in Vorbereitung. Die API bot ein Storno an, obwohl `CommerceCheckoutController::cancelOrder` es bereits ablehnte. Der neue PHP-Test bestätigte den Widerspruch. API und Web berücksichtigen nun die einzelnen Lieferstände. Während der Teillieferung fehlt die Stornoaktion, und der direkte Versuch bleibt gesperrt.

| Fall | Geprüftes Ergebnis |
| --- | --- |
| T43-03 | Das gemeinsame Lager enthielt fünf Stück S. Die offene Überweisung reservierte zwei. Die nächste Warenkorbanzeige ließ in Deutschland und Frankreich jeweils höchstens drei Stück zu. |
| T43-04 | Zwei S und ein M ergaben 65,00 EUR Warenwert. Die Ländergruppe DE/FR kostete in DE zweimal 12,00 EUR. Die engere FR-Regel kostete zweimal 6,90 EUR. Der Wechsel FR → DE → FR ergab 13,80 → 24,00 → 13,80 EUR Versand. Die französische Bestellung über 78,80 EUR enthielt 690 Cent Versand je Position. |
| T43-05 | Zwei Lager mit je zwei L erlaubten keine einzelne Dreierposition. HTTP 422, leerer Warenkorb und null reservierte L. Zusätzlich scheiterte der Abschluss eines zuvor gültigen Warenkorbs nach Aufteilung des Bestands. Die PHP-Prüfung bestätigte keine Bestellung und keine Reservierung. |
| T43-06 | Unbezahlte Positionen erschienen nicht im manuellen Versand. Nach lokaler Bestätigung erhielt S den Status „Zugestellt“, lokalen Kurier und QA111 ohne Link. M erhielt „Versendet“, DHL und QA222 mit Link. Nach erneuter Anmeldung stimmten Bestellzeile, Kaufhistorie und API überein. Fremde Verkäuferrechte, unbezahlter Versand und unzulässiges Storno wurden negativ geprüft. |
| T43-01–02 | Die beiden Preisfälle sind mit eigenem Browser- und Flutter-Nachweis in [Modul 05](module-05.md) dokumentiert. |

**Ausführung.** Die Browserkette bestand **3/3** bei 1440 × 900, 768 × 1024 und 390 × 844. Die PHP-Suite bestand mit **53 Tests und 488 Assertions** auf frischem SQLite `:memory:` einschließlich der Preisfälle. Die fünf Flutter-Testdateien bestanden mit **16 Tests** und simuliertem Transport. Die lokalen PHP-Einstellungen meldeten veraltete session.sid-Optionen. Die erste Testkonfiguration enthielt nur Deutschland. Für die Länderauswahl wurde ein synthetisches FR-Profil angelegt. Die isolierten PHP-Tests verwenden ebenfalls ausschließlich fiktive Überweisungsangaben.

~~~powershell
node scripts/browser-qa.mjs --shop setup
node node_modules/vite/bin/vite.js build --mode browser-qa --outDir tmp/browser-qa-shop/public/browser-qa-build --no-emptyOutDir
node node_modules/@playwright/test/cli.js test -c tests/Browser/playwright.shop.config.mjs --max-failures=1
php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result --no-coverage tests/Feature/MarketplaceLogisticsTest.php tests/Feature/MobileCommerceBuyerApiTest.php tests/Feature/MobileCommerceSellerApiTest.php tests/Feature/CommerceCartQuoteReviewTest.php tests/Feature/GuestMobileMarketplaceTest.php tests/Feature/CommerceRefundReconciliationTest.php tests/Feature/RidePricingFlowTest.php
dart "$env:FLUTTER_ROOT/bin/cache/flutter_tools.snapshot" --no-version-check test --no-pub --concurrency=1 --reporter=expanded test/marketplace_shipments_test.dart test/commerce_quote_review_test.dart test/product_logistics_test.dart test/marketplace_filters_test.dart test/guest_marketplace_test.dart
~~~

Der Flutter-Befehl lief in `mobile/airmius_mobile`. Die Shop-Konfiguration verwendet eine separate Datenbank unter `tmp/browser-qa-shop` und Port 44907 auf dem lokalen Rechner. Nur der Modus `--shop` erlaubt `seed-shop` und `confirm-shop <orderId>` über die Shop-Testvorbereitung nach dem geschützten Laravel-Bootstrap. Ohne diese eigene Konfiguration wird der Test übersprungen, damit keine gemeinsamen Zahlungsdaten geändert werden. Kein Aufruf eines Zahlungs- oder Paketdienstes, keine echten Bankdaten, keine Prüfung auf physischen Geräten oder mit konkurrierenden Datenbanktransaktionen.

## 15.12.2026 · Runde 49

Erstattungen bleiben nach einem Transportfehler wiederholbar. Interne Schlüssel und Fehlertexte fehlen in der regulären Ausgabe. [Gemeinsamer Testbericht](runde-49.md).
