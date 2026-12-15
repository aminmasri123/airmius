# Modul 18/19 – Abos und Plattformfunktionen

## 15.12.2026 · Runde 47 · Outfitabos und Lieferungen

[Späte Seiten und Zuordnungen](admin-outfits-r47.md) bis 151 Lieferungen sowie 501 Sponsoren und Sportarten geprüft. Die vierte Erinnerung bleibt gesperrt. Die Oberfläche kennzeichnet kundenlesbare Antworten ausdrücklich. Zustellung im Test simuliert.

## 15.12.2026 · Runde 38 · Rechnungseingang

Im [Vergleich mit 2.000 Testbelegen](invoice-window-r38.md) lädt die Übersicht nur die angezeigten 25 Rechnungsmodelle. Die API enthält zusätzlich 50 separate Abo-Rechnungen. Alte übersetzte Outfit-Nummern und Belege ohne explizite Referenz wurden abgeglichen. In den Einnahmen bleibt jede Währung separat.

## 15.12.2026 · Runde 35 · T45-06 lokal bestanden

Der [Abgleich für Websiteprojekte](website-draft-access-r35.md) löst die Abweichung aus Runde 28. Private Dateien können vor der Einreichung gespeichert werden. Normale Nachrichten bleiben bis zur Freigabe gesperrt. [Web](website-draft-live-r35.md) und [Flutter](website-draft-mobile-r35.md) prüfen auch den Konflikt bei einer zwischenzeitlich geänderten Dateiliste.

## 15.12.2026 · Runde 28 · Anhänge beim Websiteprojekt

Die Gegenprobe in `WebsiteProjectCollaborationTest` sendet zwei PNG-Dateien ohne Nachrichtentext vor der Einreichung und wiederholt den identischen Aufruf danach. Zunächst werden beide Dateien mit HTTP 409 abgewiesen. Es entsteht keine Nachricht oder Benachrichtigung. Nach Einreichung sind die beiden privaten Anhänge für die zuständige Verwaltung abrufbar. Bei Wiederholung bleiben genau eine Nachricht, zwei Anhänge und eine Benachrichtigung erhalten. T45-06 bleibt teilweise belegt, weil die Checkliste schon im privaten Entwurf Anhänge vorsieht.

## 15.12.2026 · Runde 27 · Aborechnungen

Die Liste in der Webverwaltung ist durchsuchbar und blätterbar. Flutter bietet eine Zahlungsbestätigung für die zulässigen offenen Zustände an. Der [Test mit 52 Rechnungen](admin-commerce-handoff.md) umfasst die zweite Seite, ähnliche Konten, eine Verbuchung, die richtige Verlängerung und den erneuten Versuch.

## 15.12.2026 · Runde 23 · Vereinsabläufe, App-Abgleich und Wiederholungen

### T36-13 · Meldungen zwischen Flutter und Web

Ausgangspunkt war eine synthetische Rechnung, die die Vereinsleitung in Flutter anlegte. Das Mitglied sah die neue Mitteilung im Web. In einer getrennten Flutter-Sitzung wurde das Lesen zunächst lokal vorgemerkt. Der Zähler blieb bis zum erfolgreichen Abgleich unverändert. Der Test erzeugte die Transportschicht neu, lud die gespeichert vorliegende Änderung und sendete sie über den Fachendpunkt. Nach dem Neuladen im Web war die Meldung gelesen. Das Mitglied setzte sie dort auf ungelesen und öffnete eine neue App-Sitzung. Nach dem Entfernen in Flutter blieb die Meldung bei zweimaligem Abruf und nach Neuladen im Web verschwunden. Edge und echter Flutter-HTTP-Client gegen dieselbe lokale Laravel-Datenbank, drei Fenstergrößen bestanden. Die Datei resync_bridge_test.dart gehört zur separaten Testsuite test_qa.

Der mobile Abgleich meldete zuvor nicht unterstützte Filter für geänderte Objekte. Auch Anfragen mit nicht verarbeiteten Sammelaktionen erhielten 200. Der Vertrag vom 15.12.2026 kennzeichnet Vollabrufe. GET und POST auf /api/v1/mobile/sync liefern den aktuellen Zustand. Übermittelte Aktionen werden mit 422 zurückgewiesen. Änderungen erfolgen über ihre fachlichen Endpunkte. MobileResyncTest prüft auch den Wechsel zwischen zwei Konten, eine beendete Zugehörigkeit zu einem von zwei Vereinen und einen privaten Termin eines fremden Teams. Die Zähler folgen den sichtbaren Daten.

### Erneuter Versand

Die App entfernte bei der Verarbeitung alle gespeicherten Einträge vor der ersten Antwort. Bei vorübergehender Ablehnung blieben sie zum Teil verloren. Gleichzeitige Aufrufe teilen jetzt einen laufenden Versand. Die Warteschlange bleibt bis zur Antwort gespeichert, erhält bei temporären Fehlern die Reihenfolge und verwendet denselben Vorgangsschlüssel. Die API speichert die vorübergehenden Ablehnungen 408, 425 und 429 nicht als abgeschlossen. Der Nachtest prüft auch 503 und die wiederholte erfolgreiche Antwort. Die Wirkung des Schlüssels setzt einen unterstützenden Endpunkt voraus.

Elf gezielte Flutter-Tests bestanden. Abgedeckt sind unter anderem 429, 503 und 599, Neustart der Transportschicht, Abmeldung während der Übertragung, Kontowechsel und Ausschluss von Zugangsdaten und KI-Eingaben. Der Test steuert den Offlinezustand und den erneuten Versand ausdrücklich. Automatisches Erkennen von Verbindungswechseln im laufenden Betrieb, ein Neustart des Betriebssystems und tatsächliche Mobilfunkunterbrechungen bleiben offen.

## 14.12.2026 · Runde 22 · Eingaben und Wiederanlauf

Lokaler Arbeitsstand `chat-upload-hotfix` unter Windows. Geprüft wurden der Challenge-Editor, eigene Entwürfe, das Formular für Fahrgemeinschaften und die Vereinsübersicht „Vereine & Teams“. Diese Beispiele belegen die genannten Schritte. Sie erlauben keine pauschale Freigabe sämtlicher Formulare.

| Fall | Nachweis und Grenze |
| --- | --- |
| T35-01 | Leerer Titel und reine Leerzeichen bleiben auf dem ersten Schritt. Nach der Korrektur lässt sich ein einzelnes Ö übernehmen. Das Webfeld begrenzt auf 140 UTF-16-Einheiten. Die Laravel-Tests prüfen 140 und 141 Unicode-Zeichen, Leerraum und einen gültigen Ein-Zeichen-Titel. Ein Emoji kann im Browser zwei Einheiten belegen. |
| T35-02 | Einen langen Titel mit München, Akzent und Emoji ohne Leerzeichen und eine Beschreibung mit Umlaut und Emoji gespeichert. Der Titel blieb nach dem erneuten Abruf in Karte und API vollständig. Kein Export dieser Entwürfe geprüft. |
| T35-03 | Ride-Formular mit Komma, Dezimalpunkt und arabischen Ziffern, anschließend Abgleich von Abfahrt und kleinster Währungseinheit über die API. Ein vergangener Abfahrtstermin verletzt die Eingabegrenze. In der Challenge-API war 0,001 als Ziel zulässig, obwohl `2026_08_30_000001_create_social_challenges.php` für Ziel und Fortschritt zwei Nachkommastellen definiert. Jetzt prüfen API, App und Web diese Genauigkeit. Grenzwerte 0,01 und 999999999, ungültige Werte, 30. Februar und Ende vor Beginn im PHP-Test. Keine Prüfung aller Währungen. |
| T35-04 | Das Fahrtformular wurde auch bei 320 × 568 und 844 × 390 Pixeln ausgefüllt und abgeschickt. Die Schaltfläche war nach Scrollen am Mittelpunkt erreichbar. Touch emuliert, keine echte Bildschirmtastatur. |
| T35-05 | Bei 200 % CSS-Schriftgröße traten zwei Fehler auf. Mobil beanspruchte „Trainingsziel“ 204 statt der verfügbaren 88 Pixel. Bei 768 Pixeln nahm die dauerhaft sichtbare Seitenleiste 576 Pixel ein. Die Navigation berücksichtigt jetzt auch die tatsächliche Grundschrift und der Editor verteilt seine Schritte nach verfügbarem Platz. Die Kopfzeile der Vereinskarte darf umbrechen. Der Test wechselt bei `/teams` zwischen Standard und 200 %, prüft Öffnen, Fokus, Escape, Vereinsname sowie das Aufklappen der Teams und wechselt zurück. Zusätzlich werden im Challenge-Editor Schrittnamen und Zeitfenster auf Überlauf geprüft. Kein nativer Systemzoom. |
| T35-06 | Im Fahrtdialog nach Fokussierung der Schaltfläche mit Enter geöffnet, Tab und Umschalt+Tab verwendet, mit Escape geschlossen und Rückkehr zum Auslöser geprüft. Auch das aufklappbare Menü gibt den Fokus zurück. Kein vollständiger Tastaturdurchlauf und kein Screenreader. |
| T35-08 | Deutsch und Französisch im hellen Theme, Englisch und Arabisch im dunklen Theme. Dokumentrichtung, sichtbare Challenge-Schlüssel und Kontrastverhältnis ab 4,5 zwischen Kartentext und Kartenhintergrund stichprobenartig geprüft. Bei leerer Liste wurde der Leerzustand verwendet. Keine vollständige Kontrastprüfung. |
| T35-09 | Den ersten Entwurfsauftrag angehalten, Ladebeschriftung und gesperrten Knopf geprüft, erneut doppelt geklickt. Bis zur Freigabe blieb es bei einem Auftrag. Beim Speichern eines Entwurfs hieß es zuvor „Wird veröffentlicht“. Die Beschriftung beschreibt nun die Speicherung. |
| T35-10 | Offline die Listenansicht gewechselt, Verbindung wiederhergestellt und erneut geladen. Bei der Anlage anschließend die Antwort nach dem echten Speichern lokal abgebrochen. Die Wiederholung lieferte dieselbe ID und `X-Idempotent-Replay`. Eine Karte blieb sichtbar. Kein Test eines dauerhaften Geräteausfalls. |
| T35-11 | Im isolierten Browserkontext nach Cookieverlust echte 401, Login und weitere Sitzung. Kontrolliert eingespeiste GET-Antworten 403, 404, 422, 429 und 503 mit technischen Testdetails führten zu verständlichen Meldungen ohne diese Details. Erneutes Laden erhielt 200. Der Konflikt 409 stammt aus dem verbundenen Ablauf. Weitere 403 und 422 in den Laravel-Tests. |
| T35-13 | Eigene Challenge-Entwürfe mit 0, 1 und 49 Einträgen. Die Seitengrößen 24, 24 und 1, erster und letzter Titel, gesperrte nächste Seite und Rückweg zu Seite zwei wurden kontrolliert. Abschnittsfilter und feste Reihenfolge geprüft. Kein frei wählbarer Sortier- oder Suchmodus in dieser Liste. |
| T35-14 | Zwei getrennte Sitzungen desselben Kontos änderten denselben Entwurf. Vorher akzeptierte der Server auch die zweite Änderung mit 200. Die beiden aktuellen Clients übergeben jetzt die Bearbeitungsversion. Der Server vergleicht sie nach erneuter Rechteprüfung unter Zeilensperre. Der veraltete Auftrag erhält 409. Eigener Text und erster Serverstand bleiben erhalten. Im Web lässt sich ausdrücklich die neue Fassung laden und anschließend ändern. PHP prüft konkurrierende Stände innerhalb derselben Sekunde und verweigert Fremdzugriff. Ältere Clients ohne Version bleiben kompatibel und haben keinen Schutz gegen Überschreiben. Keine gleichzeitigen Datenbankverbindungen unter Last geprüft. |
| T46-05 | Dasselbe Konto speicherte mit wechselnder Sprache vier künftige Fahrten. Aus 12,35, 18,09, 3.20 und ١٤٫٠٦ EUR wurden 1235, 1809, 320 und 1406 Cent. Die Abfahrt um 13:25 UTC stimmte jeweils überein. Nach Browser-Zurück aus den Challenges war die Fahrtseite weiter RTL und die API lieferte dieselben Werte. Datum per Eingabefeld, keine Prüfung des nativen Kalenderfensters oder aller Richtungspfeile. In der ersten arabischen Ansicht blieben „Neue Fahrt anbieten“, „Zieladresse“, die Kontaktangaben und die Schaltfläche „Fahrt anbieten“ deutsch. Die Übersetzungen stammen nun aus dem Fahrtenkatalog. Der Dialog ist durch seine Überschrift benannt und die Eingabefelder haben passende Beschriftungen. |

### Ausführung

- Nach der Übersetzung des Fahrtdialogs bestand `--grep T46-05` nochmals 3/3 auf dem neuen Build. In jeder Breite wurden alle vier Sprachen gespeichert und über die App-API abgeglichen. Der Test prüft die übersetzten Namen von Dialog, Zielabschnitt, Kontakt, Abfahrt und Speicheraktion. Vorher und nachher sind lokal in `tmp/qa15-learning/uxFinal/*T35-03*desktop/T46-05-ar.png` und `tmp/qa15-learning/uxRide1/*desktop/T46-05-ar.png` zu sehen. Die intern aufklappbare Ländersuche und weitere Dialoge der Fahrtseite waren nicht Teil dieser Nachprüfung. Zusätzlich bestanden `tests/Browser/ride-capacity.spec.cjs` mit 9/9 isolierten Komponententests sowie `tests/Unit/RideSharingPhase38ContractTest.php` mit 5/5 Tests und 71 Assertions.
- Die sieben verbundenen Abläufe bestanden auf drei Breiten mit 21/21 Kombinationen in `uxFinal`. Die anschließende Bildprüfung nach Anmeldung mit arabischem Konto zeigte in der Challenge-Liste noch deutsche Texte. Beim Sprachwechsel ersetzte der später geladene allgemeine Katalog den bereits ergänzten Abschnitt. Die Seite ergänzt ihn nun bei Aktivierung der arabischen Sprache. Der Nachtest `--grep Arabic` in `uxArabic` bestand separat 3/3 auf dem neuen Build. Er prüft Überschrift, Privatkennzeichnung, Öffnen des Editors und Zurück zur erhaltenen arabischen Eingabe.
- Zusätzlich lief `node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/playwright.config.cjs tests/Browser/challenge-progress.spec.cjs` mit 6/6 erfolgreichen Komponentenprüfungen in Edge. Die API-Antworten in diesem Lauf wurden simuliert.
- Edge und Playwright bei 1440 × 900, 768 × 1024 und 390 × 844 Pixeln. Eigene SQLite-Datei unter `tmp/qa15-learning`, Laravel auf `127.0.0.1:44916`. `tests/Fixtures/browser_qa_usability.php` erzeugt synthetische Konten per `seed-usability`. Ausgehende Browseraufrufe und WebSockets gesperrt, Adressvorschläge lokal leer, HTTP-Fremdaufrufe serverseitig gesperrt, Mailversand simuliert. Aufruf über `node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/usability.config.cjs tests/Browser/usability-live.spec.mjs`.
- PHP 8.4.27 mit PHPUnit 11.5.56, `APP_ENV=testing`, SQLite `:memory:`, Array-Mailer. `php -d memory_limit=768M vendor/phpunit/phpunit/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit `ChallengeFeatureTest`, `RideFeatureTest`, `RidePricingFlowTest`, `RideMembershipAccessTest`, `MobileRideApiTest`, `RideAddressTest` und `RideGeocodingTest` unter `tests/Feature`. 75 Tests mit 1.562 Assertions bestanden. Zwei lokale PHP-Hinweise zu veralteten Sitzungseinstellungen.
- Flutter zentral im Projekt `mobile/airmius_mobile`. Ausgangslauf aller sechs Challenge- und drei Ride-Testdateien 42/42. Der neue Widget-Test prüft PUT mit Version, Konfliktnachricht ohne Diagnose und geöffneten Editor. Nachtest `test/challenge_feedback_test.dart` und `test/challenge_small_screen_test.dart` mit 7/7. Nach Ergänzung der Dezimalprüfung gemeinsamer Lauf der beiden Dateien mit `test/challenge_input_test.dart`, `test/challenge_progress_test.dart` und zwei weiteren Rechnungsdateien insgesamt 23/23, statische Analyse grün. Kein Gerätetest.

## 14.12.2026 · Runde 21 · Tarife, Abrechnung und Outfit

Lokaler Arbeitsstand `chat-upload-hotfix`, Windows, Edge mit Playwright gegen Laravel und eine eigene SQLite-Datei auf `127.0.0.1:44916`. Die sechs Szenarien in `tests/Browser/plans-live.spec.mjs` verwenden `tests/Fixtures/browser_qa_plans.php` mit `seed-plans`. Getrennte Sitzungen für Käufer, fremdes Mitglied, Verwaltung zweier Vereine, Konto mit Zahlungsrückstand und Admin mit zweitem Faktor. Synthetische Überweisungen, lokale Nachrichten und gesperrte Fremdaufrufe. Keine echten Zahlungs-, Versand- oder Mailvorgänge.

### Zusammenhängende Abläufe

Die vier Kernabläufe und die zwei ergänzenden Fälle T33-14 und T45-06 liefen nach den Korrekturen in Edge bei 1440 × 900, 768 × 1024 und 390 × 844 Pixeln durch. Damit bestanden in den Teilgruppen alle 18 Kombinationen. Geschützte API-Abfragen prüften die Ergebnisse der Oberflächen. Auf den aufgenommenen Seiten blieb die Dokumentbreite innerhalb des Fensters.

| Fall | Geprüftes Verhalten und Grenzen |
| --- | --- |
| T31-01 | Im Web standen 9,50 € monatlich und 95 € jährlich, der Checkout sandte immer den Monatswert. Jetzt ist die angebotene Laufzeit wählbar. Bei mehreren Vereinen bleibt der Tarif für den zweiten Verein verfügbar. Der erste Verein mit diesem Tarif ist aus der Auswahl ausgeschlossen. |
| T31-02 | Nach einem Laufzeitwechsel war die Zustimmung erneut nötig. Der Jahresauftrag mit 1,50 € Rabatt erzeugte genau eine offene Überweisung über 93,50 € samt Referenz, ohne Vereinszuordnung. Erst die Buchung in der Web-Verwaltung aktivierte das Abo. Die App-API berücksichtigt den Code jetzt ebenfalls. Ungültige, verbrauchte und vollständig rabattierende Codes prüft der Server vor Auftragserstellung. |
| T31-03 | Die Team-API nahm das erste Team an. Die zweite Anlage blieb vor und während des offenen Vereinsupgrades bei HTTP 422. Nach der Buchung gelang sie mit 201, das dritte Team blieb gesperrt. Beide Team-IDs blieben erhalten. Der zweite Verein erhielt kein Upgrade. |
| T31-04 | Fremdkündigung 404, eigene Kündigung im Dialog mit Bestätigungswort und Status `cancels_at_period_end`. Die Nutzung bis zum Endtermin, der Rechteverlust danach und die einmalige Verarbeitung am Stichtag sind in PHP belegt. Im Browser wurde der Stichtag nicht vorgespult. |
| T31-05 | Offene Rechnung im Konto und laufende Schonfrist per API geprüft. Vor der Korrektur blieb das Periodenende trotz bezahlter Verlängerung in der Vergangenheit. Nun stimmen das neue Ende und der nächste Rechnungstermin mit der Rechnung überein, das Abo ist aktiv und die Nachfrist entfernt. Eine zweite Bestätigung liefert 422 ohne Zustandsänderung. |
| T31-06 | In den Kontoeinstellungen stehen Plattformrechnung und Vereinsbeitrag nebeneinander. Die getrennten Downloadrouten lieferten im eigenen Konto je eine PDF-Datei, im anderen Konto je 404. Dateikennung und Zuordnung geprüft, kein vollständiger PDF-Textvergleich. Für Marketplace-Rechnung und Gutschrift T30-09 gilt weiterhin [Runde 20](module-07.md). |
| T31-07 | Stilprofil über die App-API, dann Größe M, Empfänger und Lieferadresse über das Web. Eine Zustimmung allein ließ die Bestellung gesperrt. Nach beiden Bestätigungen 24,90 € nach Zuschuss und `pending_payment`. Der Dialog nutzt nun die gemeinsame Modalkomponente. |
| T31-08 | Zahlung über die Admin-API erzeugte eine Lieferung. Versandnummer im Web, Zustellung über die API, danach Falschlieferung im Web gemeldet. Fremde Pause 403. Pause, Fortsetzung und Kündigung durch den Käufer änderten den gelieferten Zustand nicht. |
| T33-13 | Web-Rechnung anhand der Nummer ausgewählt und als bezahlt markiert. Ersterwerb und Verlängerung im jeweiligen Kundenkonto geprüft. Fremdzuordnung, bereits bezahlte und stornierte Vorgänge mit 422 abgewiesen. Die Liste bietet keine separate Suchmaske. Weitere Zuordnungsvarianten offen. |
| T33-14 | In der Web-Verwaltung Marketplace, Bestellungen, Steuern, Versand und Rabatte geöffnet. Einmaligen 10-Prozent-Gutschein angelegt. Die App-API berechnete 8,55 € statt 9,50 €. Nach der Zahlung stand der Zähler auf eins. Weitere Produkt-, Steuer-, Versand- und Rechteprüfungen in PHP. Die Einzelaktionen im Web wurden nicht vollzählig durchgespielt. |
| T33-15 | Die PHP-Tests zu Auszahlung, Erstattung und Adminrechten liefen erneut. Den verbundenen Käufer-, Anbieter- und Adminlauf mit Wiederholung und Buchungsvergleich dokumentiert [Runde 20](module-07.md). Keine erneute Marketplace-Browserprüfung in Runde 21. |
| T36-05 | Lokale PHP-Tests mit gültiger, doppelter und falscher Signatur. Zusätzlich scheitert eine Stunde alte Stripe-Signatur mit 400. Ein frisch signiertes, verspätetes Ereignis erhält nach Storno 200 und löst keine Aktivierung aus. Keine Verbindung zu einem Zahlungsanbieter. |
| T45-06 | Der Admin sah den Vereinsentwurf weder in der Suche noch über den Direktzugriff (403). Nach Einreichung erschienen das Projekt, zwei bytegenau geprüfte PNG-Anhänge und die Antwort im richtigen Verlauf. Abweichung zur Matrix vom 14.12.2026 bleibt offen. `WebsiteProjectAccess::comment`, `WebsiteProjectController::storeMessage` und `WebsiteProjectConversation.vue` erlauben Nachrichten mit Anhängen erst nach Einreichung. Im Entwurf kein Dateifeld und HTTP 409 für die Nachricht. Keine Änderung der Freigaberegeln. |

### Nachkontrolle T31-02 und T33-14 · Einmalgutschein bei offenen Bestellungen

Vor der Korrektur belegte `SubscriptionCheckoutParityTest` auf zwei synthetischen Konten zwei gleichzeitig offene Überweisungen für denselben Einmalcode. Web und App-API erzeugten je eine Rechnung über 8,00 € statt 9,50 €. Der Einlösezähler stand noch auf null. Es wurde kein Geld bewegt.

Web und API sperren nun bei der Auftragserstellung innerhalb derselben Datenbanktransaktion den Gutschein und rechnen `pending` und `awaiting_transfer` auf sein Limit an. Die zweite Bestellung erhält HTTP 422 mit einem lokalisierten Hinweis. Die erste Rechnung bleibt unverändert. Nach Storno durch den ersten Kunden kann der zweite Kunde den Code nutzen. Ein zweiter Test prüft ein Limit von zwei mit einer gezählten Einlösung und einem weiteren offenen Auftrag. Sobald dieser fehlschlägt, wird der Code wieder verfügbar. Der Zähler erhöht sich weiterhin erst bei Zahlungsbestätigung.

Die Anfragen liefen nacheinander bei gleichzeitig offenen Aufträgen. SQLite belegt die fachliche Prüfung, keinen Lasttest mit parallelen Datenbankverbindungen und produktiven Zeilensperren. Bestehende Aufträge und Zahlungen bleiben unangetastet. Offen gelassene Bestellungen zählen bis zum Statuswechsel. Eine automatische Ablauffrist wurde nicht eingeführt.

### Technische Nachweise

- Nachkontrolle der Gutscheinprüfung in `SubscriptionCheckoutParityTest`, `GuestPricingCheckoutSecurityTest` und `ClubSubscriptionPermissionTest` mit 17/17 Tests und 220 Assertions. Abschließend bestanden nach Ergänzung des Hinweises auf Deutsch, Englisch, Französisch und Arabisch alle 125 Tests mit 1.602 Assertions in den unten genannten Klassen einschließlich der zwei neuen Tests und zusätzlich `GuestPricingCheckoutSecurityTest`. Die Browserläufe fanden vor dieser Nachkontrolle statt.
- Lokaler Browserlauf in Teilgruppen mit `node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/plans.config.cjs tests/Browser/plans-live.spec.mjs` und Fallfilter. Deutsche Oberfläche, Touch und Mobilansicht emuliert.
- PHP 8.4.27 und PHPUnit 11.5.56, `APP_ENV=testing`, SQLite `:memory:`, Array-Mailer und `php -d memory_limit=768M vendor/phpunit/phpunit/phpunit --bootstrap vendor/autoload.php --do-not-cache-result`. 114 Tests mit 1.498 Assertions bestanden. Zwei lokale PHP-Hinweise zu veralteten Sitzungseinstellungen. Ausgewählte Klassen unter `tests/Feature` waren `AdminSubscriptionManagementTest`, `ClubSubscriptionPermissionTest`, `SubscriptionLifecycleContractTest`, `UserSubscriptionAccountManagementTest`, `OutfitSubscriptionModuleTest`, `MobileOutfitSubscriptionApiTest`, `MobileAdminOutfitApiTest`, `OutfitSubscriptionLocalizationContractTest`, `SubscriptionLocalizationContractTest`, `ProviderWebhookAndBankIdempotencyTest`, `PaymentWebhookSignatureTest`, `MemberBillingInvoiceAccessTest`, `MobileAdminBackofficeApiTest`, `SubscriptionCheckoutParityTest`, `MobileAdminCommerceParityApiTest`, `MarketplacePayoutServiceTest`, `CommerceRefundReconciliationTest`, `WebsiteProjectTest`, `WebsiteProjectCollaborationTest`.
- `node --test tests/Frontend/pricingUx.test.mjs` bestand 10/10 einschließlich Vereinswahl, erneuter Zustimmung und Wiederholung des gleichen Auftrags.
- Flutter zentral im Projekt `mobile/airmius_mobile`. Die ausgewählten Abo-, Outfit-, Admin- und Rechnungstests in `test/widget_test.dart`, `test/member_invoices_test.dart` und `test/admin_commerce_lists_export_test.dart` bestanden im Ausgangslauf mit 14/14 und 18/18. Der neue Test `test/subscription_checkout_test.dart` fand bei 390 Pixeln einen Überlauf um 13 Pixel in der Preiszeile. Nach der Korrektur 1/1 sowie statische Analyse grün. Widget mit Testclient, kein physisches Mobilgerät.

## 14.12.2026 · Runde 8 · Navigation und Vereinsaufgaben

Acht Testkonten öffneten alle sichtbaren Ziele der Seitenleiste und kehrten zur Ausgangsseite zurück. Die 228 Wege pro Breite schließen die Speicherverknüpfung mit ein. Die aktive Markierung folgt dem Ziel. In Flutter stellt Zurück das vorherige Modul mit Unteransicht wieder her. Beim Entzug einer Rolle können alte Verlaufseinträge keine nicht mehr erlaubte Vereinsansicht wiederherstellen.

## 14.12.2026 · Runde 7 · Web und Flutter

Gespeicherte Ansichten lassen sich in der globalen Suche, bei Mitgliedern, Rechnungen, Dateien und Events umbenennen. Web und Flutter haben eine gemeinsame Ansicht wechselseitig geändert. Die Suche wurde im Web mit acht Trefferarten geprüft. [Prüfprotokoll und Grenzen](../TEST_RESULTS.md).

## 14.12.2026 · Nachprüfung der Navigation, Runde 6

Das unten beschriebene offene Prüffeld wurde eingegrenzt. T03-02 und T03-03 sind im Web für das Sportler- und Vereinskonto auf drei Bildschirmbreiten belegt. Bei T03-01 wurden der Tastaturfokus und der Wechsel zwischen kleinem und großem Fenster korrigiert und geprüft. In T02-11 haben der Browser und der Flutter-Client die Menüreihenfolge desselben Kontos ausgetauscht. Ein weiteres Konto behielt seine eigene Anordnung. Es fehlen insbesondere der vollständige Rückweg je Eintrag, leere Vereine und Rollenwechsel im laufenden Betrieb. [Prüfprotokoll](../TEST_RESULTS.md).

**Gemeinsame Nachprüfung am 14.12.2026, Runde 4.** Monatliches Limit für die KI-Planung. 13 Tarifvarianten prüften jeweils den letzten verfügbaren Plan, das erschöpfte Kontingent, fehlende Berechtigungen und den Monatswechsel. Dafür war die Funktion nur im Test aktiviert und der HTTP-Anbieter simuliert. Kein Verbrauch des IONOS-Kontingents und keine Aussage über die produktive Warteschlange. [Testergebnisse](../TEST_RESULTS.md).

14.12.2026 · Windows · isolierter Worktree 2731 · Basis c7b9165e1 mit lokalem Diff.

## Befunde und Änderungen

- T03-10, T35-09 bis 11, T35-14. AppMobileSearchOverlay.vue übernahm jede Antwort beim Öffnen. Nach Schließen und Wiederöffnen konnte eine alte Liste neue Einträge verdrängen. Nur die jüngste Anfrage aktualisiert Liste, Fehler und Ladezustand. Änderungen laufen nacheinander. Nach Ladefehler bleibt der Namensentwurf beim erneuten Laden erhalten.
- T35-04 bis 08, T35-13, T37-07, T46-03. Der Dialog scrollt vertikal. Lange Namen und der Kopf dürfen umbrechen. Im isolierten Chromium-Test mit Übersetzungsschlüsseln betrug der Überlauf bei 360 px vor der Kopfkorrektur 44 px, danach 0 px. Pfeiltasten im Namensfeld steuern keine Suchtreffer mehr. IME-Eingaben bleiben unberührt.
- Flutter global_search_screen.dart zeigte nach einem API-Fehler einen leeren Bestand. Jetzt bleibt die Fehlermeldung mit Wiederholung sichtbar, Speichern wartet auf eine geladene Liste und lässt sich während des Schreibens nicht erneut auslösen. Titel und Aktion können umbrechen. Das Namensfeld verwaltet seinen Controller selbst.

## Lokale Nachweise

PHP 8.4.27, PHPUnit 11.5.56, APP_ENV=testing, SQLite :memory:, DB_URL leer, Cache/Mail/Session array, Broadcast null, Testschlüssel, synthetische Daten und simulierte Zahlungsabläufe. Erster Lauf bei 128 MB abgebrochen. Erfolgreich mit php -d memory_limit=512M vendor/bin/phpunit --stop-on-error und folgenden Argumenten aus dem Projektstamm.

```text
tests/Feature/SavedViewTest.php tests/Feature/ClubSubscriptionPermissionTest.php tests/Feature/UserSubscriptionAccountManagementTest.php tests/Feature/SubscriptionLifecycleContractTest.php tests/Feature/MobileOutfitSubscriptionApiTest.php tests/Feature/OutfitSubscriptionModuleTest.php
tests/Feature/WorkspaceContextTest.php tests/Feature/GlobalSearchTest.php tests/Feature/DashboardDailyFlowTest.php tests/Feature/ClubWorkspaceIsolationTest.php tests/Feature/AdminCommerceListsExportTest.php tests/Feature/CommerceClubPermissionTest.php tests/Feature/GuestPricingCheckoutSecurityTest.php tests/Feature/PaymentMvpFlowTest.php tests/Feature/AdminSubscriptionManagementTest.php --filter 'workspace|global_search|private_profiles|empty_and_unknown|module_destination|dashboard_attention_is_limited|mobile_api_exposes_daily|web_lists_and_direct|coupon_can_be|addon_checkout|checkout_cancel_requires_signature_and_cancels|mobile_bank_transfer_checkout|subscription_admin_can_manage'
tests/Feature/PublicDiscoverySeoTest.php tests/Feature/PublicContentApiTest.php --filter 'public_club|public_event|sport_pages|city_discovery|sponsor'
```

| Lauf | Ergebnis | Teilabdeckung |
| --- | --- | --- |
| 1 | 51 Tests, 347 Assertions | T03-10 Eigentum, Web/API, T31-01 bis 06 Tarifwechsel, Kündigung, Kulanz und Ablauf, Rechnungen, Outfit, T34-03 getrennte Lese- und Änderungsrechte |
| 2 | 29 Tests, 604 Assertions | T03-05 bis 09, T34-05 Arbeitsbereich nach Rechteverlust, Dashboard, getrennte Vereine, Suchsichtbarkeit und Ziele, T31 Gutscheinverwaltung, Zusatzoption, Banküberweisung und Kaufabbruch |
| 3 | 6 Tests, 182 Assertions | T36-08, T40-02 öffentliche Vereine, Sponsoren, Sportarten, Städte und Events, geschützte Felder |

- Node 26, Playwright Chromium, `node --test tests/Browser/saved-views-component.cjs` bestanden. NODE_PATH zeigt auf den vorhandenen Projektordner node_modules, PLAYWRIGHT_BROWSERS_PATH=0. Kompilierte Vue-Komponente mit lokalem Build-CSS, simulierten Antworten, Übersetzungsschlüsseln und Ersatz für die Trefferliste. Je 360, 768 und 1366 × 640, RTL, 150 % Schrift, 24 lange Namen, Fehler, Wiederholen, Enter, verspätete Antwort.
- Flutter im Verzeichnis mobile/airmius_mobile mit lokalem PUB_CACHE. `flutter test --no-pub --concurrency=1 --reporter expanded test/widget_test.dart test/saved_views_api_test.dart --name "global search|global product search|subscription center|outfit center|saved view repository"` bestand mit sechs Tests. Arabisch bei 360 × 960 und 150 % Schrift, HTTP 500, Wiederholung mit erfolgreicher Liste und ausschließlich GET, Suche mit Debounce, Produktdetail, Abo-Leerzustand, Outfit und Saved-View-API. Offline-Auflösung nutzte process 5.0.5 und webdriver 3.1.0, Lockdatei unverändert zurückgesetzt. Plugin-Symlinks unter Windows blockiert. Widgettests liefen ohne erneutes Pub Get.

## Offene Integration

Kein vollständiger Durchlauf zwischen zwei angemeldeten Clients. T03-01 bis 06 und 09 Menüvarianten, leere Vereine und Rollenwechsel bis zur Ansicht im selben laufenden Client prüfen. T31 Limits je Tarif, Gutscheineinlösung im konkreten Kaufweg, Zusatzoptionen und Aborechnungsdownload in beiden Oberflächen nachziehen. T34 und T35 nur in obigen Ausschnitten. Insbesondere Eingabegrenzen, konkurrierende Geräte, Offline-Wiederanlauf, Gerätefunktionen, Update und Altbestand offen. T36-01/02/13 keine vollständige Routen-, UI- oder Synchronisierungsprüfung. T40-02 Detailnavigation und Filter in beiden Clients offen. T46 keine Prüfung mit realem Screenreader, Gerätefreigaben oder Upgrade. Keine reale App-Installation wegen fehlender Plugin-Symlinks. Der isolierte Komponententest ersetzt keinen vollständigen Web-Build. Suchmodulkatalog und Zielauflösung unverändert. Keine Freigabe der gesamten Matrix.

## 15.12.2026 · Runde 49

Bestätigungen werden gegen die gespeicherte Referenz geprüft. [Aboverwaltung](admin-subscriptions-r49.md) beschreibt fünf Listen und die verbleibenden Unterschiede bei Tarifdetails. [Gemeinsamer Testbericht](runde-49.md).
