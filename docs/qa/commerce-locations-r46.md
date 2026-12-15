# T33-21 · Lager und Verkäuferstandorte · Runde 46

15.12.2026 · Lokaler Stand `chat-upload-hotfix`. Diese Prüfung ergänzt die zwei Zeilen „Lager“ und „Verkäuferstandorte“ aus [Runde 45](admin-lists-r45.md). Die damalige Lücke im nativen Verwaltungseinstieg ist für diese beiden Listen behoben. Die übrigen Verwaltungslisten sind getrennt zu bewerten.

## Funktionsabgleich

| Bereich | Was die Verwaltung bietet | Nachweis dieser Runde |
| --- | --- | --- |
| Lager | Das Web zeigt Name, Land, Ort sowie aktive und gesamte Bestände. Suche nach Name, Ort oder Land, 20 Zeilen pro Seite. Die neue App-Liste nutzt dieselbe Reihenfolge und Suchlogik. | Web- und API-Abruf von Seite 6 bei 101 Lagern. Beide liefern denselben Datensatz und dieselben Zähler, 1 aktiv von 2. Die API enthält weder Eigentümer-ID noch genaue Lageranschrift. Ortssuche „München“, leere Treffer und Rücksprung von einer überhöhten Seite sind geprüft. |
| Eigenes Verkäuferprofil | Anzeigename, Typ, rechtlicher Name, Kontakte, Website, Logo-URL, Beschreibung, Sitzadresse und drei Veröffentlichungsoptionen. Der Status wird angezeigt. | Web speichert das Profil, die Verwaltungs-API liest es. Der bereits vorhandene Verkäufer-Endpunkt ändert den Anzeigenamen, der nächste Web-Index zeigt „Süd 🏀“. Eine reine Ansicht legt kein Profil an. |
| Eigene Standorte | Anlegen, bearbeiten, Abbrechen und Löschen mit Bestätigung. Anschrift, Öffnungszeiten, Hinweise, Bild-URL, Kontakte sowie Sichtbarkeit, Abholung und Rückgabe sind editierbar. Web zeigt alle eigenen Standorte. Die App blättert und sucht zusätzlich nach Name, Ort oder Land. | Ungültiger Name abgewiesen, API-Anlage mit Web-Kontrolle, Änderung in beiden Richtungen und Löschung. Bei 21 eigenen und einem fremden Standort enthält Seite 2 nur den eigenen letzten Treffer. Nach dessen Löschung greift wieder Seite 1. Fremde Änderung und Löschung liefern 403. |

Die Web-Vorlagen sind `AdminCommerceProductInventoryList.vue` und `AdminCommerceProviderPanel.vue` unter `resources/js/Components/Admin/Commerce/`. Für die Lagerliste selbst gibt es dort weder Bearbeitung noch Export. Die Bestandsänderung am Produkt ist ein anderer Ablauf.

## Zugriff und Fehlerkorrektur

Der neue Leseweg `GET /api/v1/admin/commerce/locations` verlangt wie `GET /admin/commerce` das Recht `subscriptions.manage`. Die App fragt `section=warehouses` oder `section=provider` mit `q` und `page` ab. Der Server liefert `private, no-store`. Ein nicht angemeldeter Abruf erhielt 401. Nach Entzug des Rechts blieb trotz `marketplace.manage` der Zugriff auf beide Listen und die Webverwaltung gesperrt. Die Schreibwege unter `/commerce/provider-*` und `/api/v1/commerce/seller/provider-*` behalten ihre eigenen Zuständigkeitsregeln.

Die Migration `2026_05_30_000002_create_marketplace_provider_profiles_and_locations.php` erlaubt gleichzeitig gesetzte `user_id` und `club_id`. Zwei zunächst rote Laravel-Tests reproduzierten mit diesem synthetischen Sonderfall die Anzeige des Vereinsprofils im persönlichen Webbereich und HTTP 200 für dessen Änderung ohne Vereinsauswahl. Der Verwaltungsindex und die persönlichen Verkäuferabfragen schließen Vereinsprofile jetzt aus. Persönliche Schreibversuche auf die doppelte Zuordnung werden mit einem Hinweis auf die Kontozuordnung abgewiesen. Die API meldet 403, die Webanfrage kehrt mit dem Fehler `authorization` zum Formular zurück. Getrennte persönliche und explizit gewählte berechtigte Vereinsprofile bleiben schreibbar. Es wurden weder Bestandsdaten untersucht noch Zuordnungen umgeschrieben.

## Ergänzende Prüfung der persönlichen Verkäuferdarstellungen

Am selben Tag ließen sich in fünf gezielten Gegenproben weitere falsche Zuordnungen bestätigen. Die öffentliche persönliche Anbieterseite und die öffentliche Produktseite zeigten den Namen des Vereins. Auch die angemeldete Produkt-API lieferte den Vereinsnamen. Die Verkäuferprüfung rechnete der persönlichen Bewerbung die Vereinsprofil-ID zu. Ohne Benutzer und Verein gab `MarketplaceProviderSummary::profileFor(null, null)` sogar das erste Profil der Tabelle zurück.

`PublicMarketplaceController` nutzt nun für Anbieter und Produkte dieselbe Profilauswahl wie `MarketplaceProviderSummary`. Ein expliziter Verein behält sein Profil, der persönliche Weg berücksichtigt nur Datensätze ohne `club_id`. Ohne Zuordnung wird kein Profil geliefert. `MarketplaceSellerReadiness` prüft die Trennung auch bei bereits mitgeladenen Profilen. Es wurde keine neue Freigaberegel eingeführt.

| Gegenprobe | Ergebnis nach Korrektur |
| --- | --- |
| Gastaufrufe `/marketplace/providers/user/{id}`, `/marketplace/products/{id}` | Der persönliche Anbieter sowie seine Produktkarte und sein Produktdetail enthalten keine Vereinszuordnung. Die Tests prüfen unter anderem Anbietername, Supportkontakt und Standorte. |
| Gastaufruf `/marketplace/providers/club/{id}` | Der ausdrücklich ausgewählte Verein zeigt seinen freigegebenen Supportkontakt und genau den einen öffentlichen Standort. Die interne Abholstelle bleibt verborgen. |
| Angemeldeter Käufer mit `GET /api/v1/commerce/products` | Der persönliche Artikel übernimmt weder den Vereinskontakt noch dessen Abholangebot. |
| Persönlicher Verkäuferantrag über Web und Verwaltungs-API | Die Prüfung meldet keine fremde Profil-ID und keine fremden Standorte. Fehlender Sitz bleibt ein Prüfpunkt. Die Kontrolle läuft mit und ohne vorgeladene Beziehung. Ein eindeutiges persönliches Profil mit eigener Abholstelle wird weiterhin berücksichtigt. |

## Reproduktion und Grenzen

* Windows, PHP 8.4.27, PHPUnit 11.5.56, `APP_ENV=testing`, eigener `TEST_TOKEN`, SQLite `:memory:`, synthetische Konten, Array-Mailer, simulierte Benachrichtigungen und blockierte externe HTTP-Aufrufe. `php vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/AdminCommerceLocationsTest.php` ergab abschließend 13/13 und 251 Assertions. Der erweiterte Lauf mit dem folgenden Filter ergab 28/28 und 410 Assertions. PHP meldete beim Start zwei veraltete Sitzungsoptionen.

```powershell
php vendor/phpunit/phpunit/phpunit --do-not-cache-result --filter 'AdminCommerceLocationsTest|MobileCommerceSellerApiTest|MarketplaceCatalogFiltersTest|test_public_marketplace_api_returns_only_published_safe_cards|test_marketplace_product_initial_html_contains_product_seo_tags|test_marketplace_provider_initial_html_contains_provider_seo_tags' tests/Feature/AdminCommerceLocationsTest.php tests/Feature/MobileCommerceSellerApiTest.php tests/Feature/MarketplaceCatalogFiltersTest.php tests/Feature/PublicContentApiTest.php tests/Feature/PublicSeoTest.php
```

* In einer separaten lokalen Flutter-Kopie ergab `dart analyze lib/screens/admin_commerce_locations_screen.dart lib/core/airmius_api_client.dart test/admin_commerce_locations_test.dart` keine Befunde. `flutter test --no-pub --concurrency=1 --reporter=expanded test/admin_commerce_locations_test.dart` bestand mit 6/6. Auf 320 logischen Pixeln in Deutsch wurden Blättern bis Seite 6, Suche, Rechteverlust, Profiländerung, Korrektur nach 422, Erhalt der Eingabe, Standortänderung und Löschbestätigung geprüft. Ein eigener Fall prüft die verständliche Sperrmeldung. Englisch bei 1024, Französisch bei 768 und Arabisch in RTL bei 320 Pixeln prüfen den Formularaufruf und System-Zurück ohne Schreibaufruf.
* Die Webnachweise beruhen auf Laravel-HTTP-Anfragen mit Inertia-Assertions. Die Flutter-Tests bedienen das Widget mit dem echten API-Client und simuliertem Transport. Sie prüfen keine angemeldete Verbindung vom Gerät zum Server, keinen Edge-Klickpfad und keinen Android-Build. Die Übersetzungen wurden nicht vollständig sprachlich abgenommen. Die Zusatzprüfung betrifft die genannten HTTP-Wege und die Profilauflösung. Sie trifft keine Aussage darüber, ob mehrdeutige Altzuordnungen im Bestand existieren. Es gab keine Datenbereinigung und keine echte Verkäuferfreigabe.
