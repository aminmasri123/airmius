# Modul 05 · Sport-Matching und Mobilität

## Runde 19 · Sportkarte, Routen und Tracking · 14.12.2026

**Stand und Prüfaufbau.** Lokaler Arbeitsbaum `chat-upload-hotfix/airmius` unter Windows, deutsche Oberfläche, isolierter Vite-Build und Laravel auf `127.0.0.1:44913` mit eigener SQLite in `tmp/qa15-nutrition`. Je Szenario neue synthetische Konten, Sitzungstrennung für Trainer, Sportler und außenstehendes Konto. Ausschließlich lokale Anbieter-Doubles. Edge mit 1440 × 900, 768 × 1024 und 390 × 844. Die sechs Szenarien von `tests/Browser/sport-map-live.spec.mjs` liefen verteilt auf gefilterte Läufe mit `node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/routes.config.cjs tests/Browser/sport-map-live.spec.mjs`. Jeweils alle drei Breiten bestanden, insgesamt 18 Szenariovarianten. Für den zentralen QA-Runner verwendet dieselbe Spec standardmäßig `seed-routes`, `tmp/browser-qa` und die abgesicherte Fixture `tests/Fixtures/browser_qa_routes.php`.

### Nachweise je Fall

| Fall | Beleg und Grenze |
| --- | --- |
| T11-01 | Standortablehnung als Browser-Rückruf, sichtbarer Fehler ohne falsche Koordinate. Danach Edge-Freigabe mit Testkoordinaten, Suche nach Stadt unabhängig von Großschreibung, leerer Treffer und erneute Details mit Adresse. Die Suche erfasst die geladenen, zugänglichen Sportplätze, maximal 80. Keine externen Kartenkacheln oder Geokodierung. |
| T11-02 | Zwei Punkte per Kartenklick und ein dritter über das Formular, Privatstatus, positive Distanz und drei gespeicherte Wegpunkte. Zweites Konto erhält 404. Direktlink öffnet den eigenen Verlauf erneut. |
| T11-03 | Name im Web geändert, mit neuem Knopf privat dupliziert, Wegpunkte und Geometrie verglichen, Kopie nach Bestätigung gelöscht. Original bleibt erhalten. Fremdkonto kann die private Route weder abrufen noch kopieren. |
| T11-04 | Zwei eigene Aufzeichnungen über die Oberfläche. Bei manueller Pause wird die GPS-Beobachtung beendet, verspätete Punkte werden verworfen. Zusammenfassung als gespeicherte Karte sichtbar, zusätzlich Dauer von rund 30 Sekunden, Distanz von rund 111 Metern und zwei Punkte per API belegt. |
| T11-05 | **Teilbeleg.** Browser während der Aufzeichnung offline geschaltet. Drei synthetische GPS-Punkte, gemeldeter Ausfall, sichtbarer Hinweis, verspäteter Punkt ignoriert. Nach Wiederverbindung gespeichert, 111 Meter und rund 30 Sekunden. Timer und Beobachtung enden. Reale Displaysperre, Hintergrundbetrieb und stille GPS-Lücken ohne Fehler-Rückruf bleiben offen. |
| T11-06 | Trainer verknüpft eine private Route über die API mit einem Teamtermin, später mit einem Plan. Mitglied öffnet jeweils die konkrete Karte im Browser. Termin- und Planzusammenfassungen enthalten keine Geometrie. Zugriff erst nach Terminverknüpfung beziehungsweise Planveröffentlichung. Nach Entfernen der jeweiligen Quelle wieder 404, auch beim Entwurf und über das fremde Konto. PHP prüft zusätzlich Rückstufung zum Entwurf und Rechte am eigenen Track. Die Verknüpfung selbst wurde über die authentifizierte API vorgenommen. |
| T11-07 | Testplatz über das Formular erfasst. Breitengrad 91 wird abgefangen. Gültiger Ort aktiv und standardmäßig privat, Fremdzugriff 404. API prüft die optionale Beschreibung und die Sichtbarkeit. |
| T09-10 | Strava in den Einstellungen geöffnet. Echte lokale Weiterleitungslogik mit OAuth-State, lokal ersetzter Rücksprung und HTTP-Doppel für Token und Aktivitäten. Synchronisation über Schaltfläche und erneuten API-Aufruf, Trennung per Bestätigungsdialog, alter Zugriff 404, erneutes Verbinden und Synchronisieren. Genau eine Aktivität und kein Testtoken in DOM oder Statusantwort. Kein produktiver Anbieter, keine externe Anmeldung. |
| T09-11 | **Teilbeleg.** Authentifizierter Browser sendet Parameter an die Web-Vorschau, 27 Wochen werden mit 422 abgewiesen. Lokale Generatorantwort und simulierte Berechtigung, Herkunft `qa`, echte Signatur und Übernahme per mobiler API erst nach Bestätigung (422, dann 201 als Entwurf). PHP belegt zusätzlich manipulierte und fremde Vorschauen. Visuelle Bedienung des Assistenten, tatsächliches Kontingent, Modell und reale Trainingsbewertung bleiben offen. |

**Korrekturen und fachliche Abgrenzung.** Die bestehende Freigabe über ein sichtbares Event oder einen zugewiesenen, veröffentlichten Plan ist gemäß `EventRouteWorkflowTest` und `TrainingRouteWorkflowTest` beabsichtigt. Dagegen lieferte `SportRoute::scopeVisibleTo` am 14.12.2026 auch bei Entwürfen die private Geometrie. Die Abfrage beachtet jetzt `releasedTo`. Nach Entzug blieben Routentitel und ID im eigenen Track sichtbar und dessen Umbenennung schlug mit 404 fehl. Der Track bleibt bearbeitbar, die nicht mehr freigegebene Verknüpfung fällt weg. Eine aktiv erneut übergebene unerlaubte ID bleibt abgewiesen.

Web und Flutter legen neue Orte standardmäßig privat an. Flutter erhält die Teamfreigabe beim Bearbeiten. Metadatenänderungen behalten importierte GPX-Zwischenpunkte, Distanz und Routendaten. Der Flutter-Test deckte außerdem einen Überlauf des Auswahlfeldes auf 390 Pixeln auf. Im Web sind Ortsdetails, Sichtbarkeitswahl, Suche und Duplizieren ergänzt. Leere Koordinaten gelten nicht mehr als Nullpunkt. Ein GPS-Fehler beendet die laufende Webaufzeichnung. Wer Punkte behalten möchte, speichert diesen Abschnitt vor einem Neustart. Das verhindert eine fiktive Verbindung zum nächsten GPS-Punkt. Die Wartezeit bis zum Speichern zählt nicht zur Dauer.

**Weitere Regressionen.** T37-04 erhält einen Teilbeleg für die Sportkarte durch zwei getrennte Vereine, fremde Teamzuordnung, Zugriff von Mitgliedern, verweigerte Änderungen sowie den Teamaustritt. Weitere Teamfunktionen sind davon nicht erfasst. Die Wiederverbindung in T11-05 erfolgte vor dem Absenden. Sie ersetzt keinen Wiederholungsnachweis nach verlorener Serverantwort in T46-01. Die Standortfreigabe in T11-01 deckt keinen QR-Kamerazugriff in T46-04 ab.

**Einzeltests.** PHP 8.4.27 mit `APP_ENV=testing`, frischer SQLite `:memory:` und `vendor/bin/phpunit --do-not-cache-result --no-coverage` für `tests/Feature/{SportMapPrivacyBoundaryTest,SportMapFeatureTest,SportMapGpxImportTest,EventRouteWorkflowTest,TrainingRouteWorkflowTest,MobileSportIntegrationApiTest,TrainingAiSafetyProofTest,TrainingAiGenerationTest,TrainingAiBatchTest}.php`. 95 Tests und 1101 Assertions bestanden. Zwei bestehende Startwarnungen zu veralteten Session-INI-Optionen. `node --test tests/Unit/sport-map-session.test.cjs` 1/1. Zentral ausgeführte Flutter-Tests `sport_map_edit_test.dart` und `sport_route_preview_test.dart` 5/5, `widget_test.dart` mit Filter `sport map` 2/2, gezielte Analyse ohne Fehler. Keine echten Standorte, Mobilgeräte, Zahlungen oder Versandwege.

14.12.2026 · Windows · isolierter Arbeitsbaum a2cf/airmius auf c7b9165e1 mit lokalen Änderungen. Synthetische Daten, SQLite im Speicher, simulierte Anbieter. Keine Freigabe für Produktion.

## Befunde und Entscheidungen

- Die Standardabfrage in beiden SportMatchingControllern filterte ausschließlich offene Angebote. Nach der letzten Zusage fehlte der Termin auch den Beteiligten. Die gemeinsame Abfrage berücksichtigt jetzt volle Angebote für Eigentümer und angenommene Bewerber. Ein expliziter Statusfilter bleibt erhalten. Bestehende Block- und Ausblendfilter bleiben aktiv.
- Die Webliste, das Swipe-Deck und zwei Flutter-Ansichten zeigten den Bedarf vor Zusagen. Sie ziehen nun die Zusagen ab. Ein volles Angebot erlaubt keine weitere Zusage in der Oberfläche. Die Serverprüfung bleibt maßgeblich.
- Vor Beginn gibt die Absage eines angenommenen Teilnehmers den Platz unter der Angebotssperre frei. Wie beim Rückzug entfernt Laravel die Bewerbung. Eine erneute Teilnahme erfordert eine neue Bewerbung und Zusage. Absagen des Veranstalters und Vorgänge nach Beginn behalten ihre bisherige Semantik. Die App lädt nach der Absage neu.
- Alte Anwesenheitseinträge allein berechtigen nicht mehr zu Änderungen. Ablehnung beendet offene Erinnerungen, abgesagte Teilnehmer erhalten keine weiteren Anwesenheitsmeldungen. Der Rückzug einer offenen Bewerbung prüft den Status auch beim Löschen.
- Im Web ignoriert die GPS-Aufzeichnung verspätete Daten und Fehler früherer Sitzungen. Bei einem synchronen Startfehler endet der Timer. Vor der Korrektur ergab der simulierte Neustart zwei Punkte statt eines.

## Prüfnachweise

| Matrix | Durchgeführt | Noch offen |
| --- | --- | --- |
| T11-01 bis 07 | SportMapFeatureTest und SportMapGpxImportTest für Web und API, darunter Orte, Routen, GPX-Eigentum, Teamgrenzen, ungültige Dateien, simuliertes Routing und Track am Trainingslog. GPS-Neustart und Fehler im isolierten Web-Composable. | Echte Kartenkacheln, Geräteberechtigung, Hintergrund und Displaysperre, Flutter-Kartenansicht, durchgängige Übergabe an Termin und Training im UI. |
| T12-01 bis 05 | Webangebot mit acht Plätzen, neun API-Bewerbungen, neunte Zusage verweigert, Eigentümer, Teilnehmer und Fremder, Ablehnung, Nachrücken, Absage, erneute Bewerbung, Adresse und Anwesenheitsschutz. Vorhandene Tests zu Teams, Umkreis, Chat, Erinnerungen und No-show. | Zeitgleiche Schreibzugriffe unter Produktions-DB-Engine, kompletter Gerätewechsel, Minderjährigen- und Familienkontext. |
| T38-01 bis 07 | RideFeatureTest und MobileRideApiTest inklusive Vereinsgrenzen, privater Details und letztem Platz. Flutter-Tests für Filter auf kleinem Display, Preisbestätigung, Benachrichtigungen, Rollen und Fehler bei Entscheidungen. | Vollständige Fahrtänderung und Absage auf zwei Geräten sowie direkter Wechsel aus dem angenommenen Matching zur Fahrt. Keine neue Kopplung oder Standortweitergabe. |
| T34, T35, T46 | GPX-Negativfälle, Formularfehler, GPS-Abbruch, Tab-Fokus, schmale Darstellung und RTL im Komponententest. | Vollständige Matrix, Upload-Wiederanlauf, Screenreader, reale Übersetzungen, Layout mit Projekt-CSS, Ladezustände und Offline-Wechsel. |

## Lokale Ausführung

- PHP 8.4.27 mit lokal kopierten Vendor-Abhängigkeiten, Testschlüssel und DB_CONNECTION=sqlite, DB_DATABASE=:memory:. Sieben Matching-Tests vorab grün. Kombinierter Versuch bei 128 MB abgebrochen. Wiederholung mit 256 MB erfolgreich, 72 Tests und 1.247 Assertions. PHP meldete veraltete session.sid-Einstellungen.
- Befehl im Projektstamm
  ~~~
  php -d memory_limit=256M vendor/bin/phpunit --no-coverage tests/Feature/SportMatchingFeatureTest.php tests/Feature/SportMapFeatureTest.php tests/Feature/SportMapGpxImportTest.php tests/Feature/RideFeatureTest.php tests/Feature/MobileRideApiTest.php
  ~~~
- Node 26, node --test tests/Unit/sport-map-session.test.cjs erfolgreich. Standort, Timer, Form und Reaktivität simuliert. git diff --check erfolgreich.
- Playwright Chromium lokal, beide Matching-SFCs mit Vue compiler-sfc kompiliert. Swipe-Deck mit Vue, Testübersetzungen und Router-Stub bei 1280, 768 sowie 320 px mit RTL und 24 px Basisschrift montiert. Bei sieben von acht Zusagen eine Person gesucht, Tab erreicht Button, Wechsel auf matched entfernt die Karte. Kein vollständiger Browserlauf mit Laravel und CSS.
- Flutter im Verzeichnis mobile/airmius_mobile mit lokalem SDK-Snapshot. Offline fehlten process 5.0.6 und webdriver 3.2.0. Lokale Paketkonfiguration mit 5.0.5 und 3.1.0, Lockdatei wiederhergestellt. Windows-Symlink-Schritt blockiert, Tests mit --no-pub möglich. 23 Tests grün. Kein Emulator oder Hardwarelauf.
  ~~~
  flutter test --no-pub --concurrency=1 --reporter=expanded test/sport_matching_places_test.dart test/sport_matching_notification_test.dart test/ride_address_test.dart test/ride_pricing_test.dart test/ride_notification_test.dart
  ~~~

Nach der Änderung am Neuladen bei Absage liefen die beiden Flutter-Matching-Testdateien erneut erfolgreich (3 Tests). Die Absage selbst ist im API-Test abgedeckt.

## Runde 12 · Mitfahrten · 14.12.2026

Lokaler Arbeitsstand `chat-upload-hotfix/airmius` unter Windows, mit synthetischen Konten. Schwerpunkt [T38-03 bis T38-07](airmius-web-pruefmatrix.csv). Die bisherigen Zusagen und der Fahrer zählen jeweils einen Platz. Offene Anfragen belegen keinen Platz.

### Befunde und Korrekturen

- **T38-03 und T38-04.** Die Kapazitätsprüfung unter der Sperre in `RideService` hielt bereits bei zwei konkurrierenden Anfragen im sequenziellen Test. Die Fahrterstellung und die Fahrerbuchung liefen jedoch in getrennten Transaktionen. Das Anlegen ist jetzt atomar. Eine veraltete Anfrage nach Änderung von öffentlich auf Freunde und eine Zusage nach der Abfahrt waren reproduzierbar erfolgreich. Der Dienst prüft Zugriff und Abfahrtszeit für Anfragen und Zusagen am gesperrten Stand. Auch ein Konto mit widerrufener Einwilligung bekommt den letzten Platz nicht zugesprochen.
- **T38-04 und T38-06.** Rückzug und Entfernung verwenden dieselbe Fahrtsperre wie die Zusage. Eine zweite Abmeldung erzeugt keine weitere Austrittsmeldung. Das Entfernen eines Mitfahrers lässt eine offene Anfrage unberührt. Die App bot in der Detailansicht des Fahrtenzentrums auch bei voller Fahrt eine Annahme an. Beide App-Einstiege und die Webliste sperren Zusagen bei voller oder vergangener Fahrt, Ablehnen bleibt möglich. Die Webliste zeigt freie Plätze, verhindert doppelte Anfragen und Entscheidungen während einer laufenden Anfrage und trennt Fahrer und Mitfahrer.
- **T38-05 und T38-07.** Abgelehnte Anfragen galten in den Listen abweichend von `RidePolicy::view` als Sichtbarkeitsgrund. Im Web blieben die abgelehnten Konten auch Empfänger späterer Änderungen. Das ist korrigiert. Entfällt der Zugriff mit dem Rückzug, enthält die API-Antwort weiterhin die Rückmeldung, aber `data: null`. Web und App prüfen die Freigabe zusätzlich vor Anzeige von Teilnehmernamen. Die Detailansicht der App übernimmt beim Neuladen nur den aktuellen Serverstand.
- **T38-01 und T38-07.** Der [Vertrag zur Terminprüfung](../PHASE_38_RIDE_SHARING_2026-10-15.md) beschreibt die Prüfung beim Verknüpfen. Die Ausgabe in den beiden `RideController` lieferte einem Mitfahrer am 14.12.2026 dennoch ID, Titel und Zeit eines fremden privaten Termins. Webliste, API-Liste und Einzelabruf berücksichtigen nun `Event::visibleTo` für das abrufende Konto.

### Prüfungen

| Umgebung und Ausführung | Ergebnis |
| --- | --- |
| PHP 8.4.27, PHPUnit 11.5.56, Laravel testing, frisches SQLite `:memory:`, kein Konfigurationscache, lokaler Speicher, Array-Mail und -Sitzung, synchrone Queue, Broadcast und Geocoding aus | Vor der Korrektur scheiterten fünf der ersten sechs neuen Fälle und beide zusätzlichen Fälle zu veralteter Sichtbarkeit und verlorenem Zugriff. Im letzten Lauf **49 Tests und 829 Assertions erfolgreich**. Die Einwilligungsprüfung verwendet ein synthetisches 13-jähriges Konto mit zuvor erteilter und danach widerrufener Einwilligung. PHP meldete veraltete session.sid-Einstellungen. |
| Node 26.13.1, Preis- und Adresskomponenten | **5/5 erfolgreich**. |
| Playwright mit lokalem Edge, montierte Vue-Seite `Rides/Index.vue`, Tailwind-Basisklassen und Hilfsklassen für diese Seite, verzögerte Inertia-Antworten simuliert, ohne Server | **9/9 erfolgreich** bei 1440 × 900, 768 × 1024 und 390 × 844. Smartphone zusätzlich RTL und 22 px Grundschrift. Geprüft wurden zwei schnelle Entscheidungen, letzter Platz, erneute Freigabe, Preisvorbehalt, lange Nachricht ohne Überlauf in der Karte, Abfahrt und Rückzug mit verbliebenen privaten Feldern in den Testdaten. |
| Flutter-Widgettests im zentralen Lauf mit simuliertem Transport, `ride_address_test.dart`, `ride_notification_test.dart` und `ride_pricing_test.dart` | **23/23 erfolgreich**, darunter volle Fahrt im Fahrtenzentrum, gesperrte Annahme nach Abfahrt und Teilnehmerdaten ohne Freigabe. |

Die Windows-Sandbox blockierte zunächst den Bootstrap von PHPUnit und den Edge-Start. Die isolierten Wiederholungen mit zugelassenem Prozesszugriff liefen durch.

~~~powershell
php -d memory_limit=384M vendor/bin/phpunit --do-not-cache-result --no-coverage tests/Feature/RideFeatureTest.php tests/Feature/MobileRideApiTest.php tests/Feature/RideAddressTest.php tests/Feature/RidePricingFlowTest.php tests/Unit/RideSharingPhase38ContractTest.php
node --test tests/Frontend/ridePricing.test.mjs tests/Frontend/rideLocations.test.mjs
node node_modules/@playwright/test/cli.js test --config tmp/qa12-rides/playwright.config.cjs --max-failures=1
~~~

**Offen.** SQLite im Speicher prüft die Zustandsfolge mit zwei älteren Kopien derselben Fahrt, keine zeitgleichen Transaktionen mit MySQL- oder MariaDB-Zeilensperren. Der Browserlauf ersetzt weder die vollständige Inertia-Navigation mit Projekt-CSS und Übersetzungen noch einen Mehrgerätetest. Keine echte Push-Zustellung, kein Gerätelauf, keine externen Dienste und keine Veröffentlichung. Der vollständige Ablauf mit unterschiedlichen Familien- und Vereinszuordnungen bleibt offen.

### Nachprüfung der Vereins- und Familienrechte · 14.12.2026

Der zuvor offene Verdacht ist bestätigt. `RidePolicy` und beide `RideController` werteten inaktive Vereinszuordnungen und alte Verknüpfungen über `guardian_user_id` oder `guardian_email` aus. Eine gültige Elternzuordnung für einen Verein erschloss auch Fahrten eines zweiten Vereins desselben Kindes. Der bestätigte zweite Elternteil ohne gespiegelte Kontodaten fehlte hingegen. Der [Migrationsvertrag](../GUARDIAN_MULTI_RELATION_STAGING_MIGRATION.md) und [FamilyCalendarService::relationships](../../app/Services/FamilyCalendarService.php) sehen vereinsgebundene Beziehungen mit Status und Gültigkeit vor.

- `RideAudience` ermittelt die nutzbaren Vereins- und Teamkontexte für Web und API. Bei laufender Entfernung oder Widerspruch genügt ein alter Teameintrag weder zum Öffnen des Moduls noch für eine Fahrt in diesem Team. Unabhängige Rechte, etwa eine aktive Mitgliedschaft in einem anderen Verein, bleiben erhalten.
- Bei einem Kind mit gespeicherten Vereinsbeziehungen gelten deren aktuell bestätigte Zuordnungen, Einwilligung und Gültigkeit. Ein Spiegel im Benutzerkonto erteilt keine zusätzlichen Rechte. Die alte Zuordnung greift nur ohne Beziehungseintrag für das Kind, bei gültiger Einwilligung und ohne Widerspruch zwischen Konto und E-Mail. Ein alleiniger E-Mail-Abgleich setzt eine verifizierte Adresse voraus.
- Eine offene Anfrage oder frühere Zusage umgeht den Entzug des Vereins- oder Teamrechts nicht. Der Anbieter darf überholte Anfragen und bestehende Belegungen weiterhin verwalten. Der Server entfernt bei einem Rechtewechsel keine Buchung automatisch. Ein betroffener Mitfahrer kann über den Rückzug den Platz freigeben, ohne Fahrtdaten zurückzuerhalten. Die Liste zeigt ihm die gesperrte Fahrt nicht mehr. Aktualisierung, Löschung, Ablehnung und Entfernung versenden keine Streckendaten an Konten ohne das erforderliche Recht.

Der erste Testaufbau legte den bereits automatisch eingetragenen Vereinsinhaber doppelt an. Nach Korrektur des Testaufbaus scheiterten alle fünf ersten Fälle am bisherigen Verhalten. Zwei zusätzliche Gegenproben belegten die Freigabe über einen alten Teameintrag und die Zustellung der Ablehnung nach Rechteverlust. Die Prüfungen verwendeten zwei getrennte Vereine und Teams, ein zwölfjähriges Kind, primäre und weitere Sorgeberechtigte, eine direkte und eine abgeleitete Mitgliedschaft sowie unbeteiligte Konten. Der Nachlauf nutzte dieselbe lokale PHP-Umgebung wie oben und blockierte in den neuen Fällen zusätzlich ausgehende Laravel-HTTP-Aufrufe.

~~~powershell
php -d memory_limit=384M vendor/bin/phpunit --do-not-cache-result --no-coverage tests/Feature/RideMembershipAccessTest.php tests/Feature/RideFeatureTest.php tests/Feature/MobileRideApiTest.php tests/Feature/RideAddressTest.php tests/Feature/RidePricingFlowTest.php tests/Unit/RideSharingPhase38ContractTest.php
~~~

**Abschließender Stand der PHP-Suite.** 57 von 57 Tests mit 1.164 Assertions erfolgreich, einschließlich acht neuer Fälle zu den Zugriffsrechten. Der letzte Fall vergleicht unverifizierte und verifizierte E-Mail, offene Einladung und Ablehnung. Die oben genannten 49 Tests sind darin enthalten. Die Nachprüfung betraf ausschließlich das Backend. Die Browser- und Flutter-Läufe oben liefen vor dieser Nachprüfung. Keine Prüfung auf realen Geräten oder mit einem Push-Anbieter.

## Runde 13 · Verbundener Webtest · 14.12.2026

**Stand und Umgebung.** Lokaler Arbeitsstand nach der Rechteprüfung aus Runde 12. Windows, PHP 8.4.27, Node 26.13.1, eigener Vite-Build mit Login, Übersicht, Mitfahrten und App-Layout. Playwright steuerte Edge in deutscher Sprache und der Zeitzone Europe/Berlin. Die getrennte Laravel-Umgebung auf `127.0.0.1:44877` verwendete ausschließlich die synthetische SQLite-Datei unter `tmp/qa13-rides`. Getrennte Browsersitzungen für den anbietenden Vereinsinhaber, Sportler, Trainer und den Inhaber eines zweiten Vereins. Der Test prüft für jede Bildschirmbreite vor der ersten Anmeldung die Kennung der isolierten Testumgebung und beschränkt die Browseranfragen auf den lokalen Ursprung.

**Befunde und Änderungen.** Vor der Korrektur zeigte die Karte für eine um 17:20 Uhr eingegebene Berliner Sommerabfahrt 19:20 Uhr an. [Die Mitfahrtenseite](../../resources/js/Pages/Auth/Dashboard/Rides/Index.vue) sendet jetzt den UTC-Zeitpunkt zur lokalen Eingabe. Bei einer Testabfahrt im Jahr 2001 entstand keine Fahrt, nach der Weiterleitung waren jedoch die Fehler leer (`props.errors = {}`), der Dialog schloss und es erschien eine Erfolgsmeldung. Das Formular prüft jetzt die zehn Minuten Vorlauf aus [RideController::validatedRideData](../../app/Http/Controllers/RideController.php) vor dem Versand. Der Listenfilter bietet alle sichtbaren Termine an. Im Angebot stehen beim ausgewählten Verein oder Team nur dazu passende Termine. Die Karte zeigt die übersetzte Sichtbarkeit statt des Werts `club`. Beschriftungen, dekoratives Pluszeichen und die doppelte Schließen-Schaltfläche wurden im Dialog und am Einstieg korrigiert.

**Nachprüfung der Fehlermeldung.** Bei identischem Start und Ziel lehnte Laravel die Eingabe ab. Zwei verzögerte Adressabfragen (`GET /rides/locations`, HTTP 503 bei deaktiviertem Geocoding) liefen zwischen dem POST mit HTTP 302 und dem Abruf der Seite. Das GET der Seite lieferte keine Feldfehler und es entstand keine Fahrt. Liefen die beiden gleichen Abfragen vor dem POST, kamen beide Feldfehler an. Laravel entfernt beim Speichern der Sitzung kurzlebige Meldungen des vorigen Requests (`Illuminate\Session\Store::ageFlashData`). Inertia fand danach keine Fehler mehr. Die zentrale Formularrückmeldung wertete die leere Fehlerliste ohne Fehlermeldung als Erfolg.

Der [Endpunkt für Adressvorschläge](../../app/Http/Controllers/RideLocationController.php) erhält bei Webabfragen gezielt vorhandene Meldungen in `errors`, `success` und `error` für die folgende Seite. Die alte Eingabe einschließlich privater Adressen wird nicht verlängert. Der [Regressionstest](../../tests/Feature/RideAddressTest.php) scheiterte zuvor an der fehlenden Eigenschaft `errors.from`. Er prüft die Zwischenabrufe, die Anzeige von Fehler und Erfolg jeweils auf der ersten Seite und ihr Verschwinden beim nächsten Aufruf. Andere Hintergrundabfragen und konkurrierende Schreibvorgänge derselben Sitzung wurden nicht allgemein untersucht.

| Prüffall | Beobachteter Ablauf bei 1440 × 900, 768 × 1024 und 390 × 844 |
| --- | --- |
| T38-01 | Ein anderer Termin im Filter blendet die Fahrt aus. Vereinsspiel, Start-PLZ 50667 und Zielstadt Bonn liefern die Karte mit Ziel, Uhrzeit und einem freien Platz. |
| T38-02 | Negative Platzanzahl verletzt die Feldgrenze. Vergangene Abfahrt bleibt zur Korrektur im Dialog. Auch bei serverseitiger Ablehnung identischer Orte bleibt der Dialog mit Feldfehlern und erhaltenem Kontakthinweis offen. Nach der Korrektur ist das Angebot mit zwei Plätzen einschließlich Fahrer dem Vereinsspiel zugeordnet. 17:20 Uhr am 14.07.2031 entspricht 15:20 UTC in der API. |
| T38-03 | Zwei Anfragen mit Preisbestätigung lassen zunächst einen Platz frei. Nach Annahme der ersten Anfrage sind null Plätze frei. Der Fahrer lehnt die zweite Anfrage ab. Auch mit der offenen zweiten Anfrage ragt der Karteninhalt nicht über die Kartenbreite hinaus. |
| T38-04 · Teilbeleg | Zwei getrennte Sitzungen stellen nacheinander Anfragen auf den letzten Platz. Die zweite Zusage ist nach der ersten gesperrt. Kein gleichzeitiger Schreibzugriff auf MariaDB oder MySQL. |
| T38-05 | Das Bearbeiten zeigt wieder 17:20 Uhr. Der bestätigte Mitfahrer sieht nach Neuladen 17:45 Uhr und den neuen Kontakthinweis. Nach Löschbestätigung verschwindet das eigene Testangebot für beide Konten. Detailabruf und Buchung über die alte ID liefern HTTP 404. |
| T38-06 | Verlassen gibt genau einen Platz frei. Die Karte zeigt den Platz sofort und nach Neuladen. Eine erneute Anfrage und Zusage belegen ihn wieder. |
| T38-07 | Das vereinsfremde Konto sieht keine Karte und erhält HTTP 403 beim Detailabruf. Start- und Zielstraße, Treffpunkthinweis und Kontakt werden erst nach Zusage angezeigt. Beim abgelehnten Konto bleiben sie verborgen. Nach dem Verlassen verschwinden die Angaben sofort und nach Neuladen. |

**Ausführung.** [Verbundener Test](../../tests/Browser/ride-booking-live.spec.mjs) 3/3 erfolgreich. Die erneuten Läufe der Vue-Komponententests ergaben 9/9 und die der Node-Tests 5/5. Die PHP-Nachprüfung mit frischem SQLite `:memory:` in der oben beschriebenen Testumgebung ergab 58/58 erfolgreiche Tests mit 1.219 Assertions. Die Hinweise zu veralteten PHP-Einstellungen für Sitzungen bestanden weiterhin. Die lokalen Hilfsdateien im temporären Verzeichnis waren ausschließlich für diesen Lauf bestimmt.

~~~powershell
node tmp/qa13-rides/build.mjs
node tmp/qa13-rides/isolated.mjs setup
node node_modules/@playwright/test/cli.js test -c tmp/qa13-rides/live.config.cjs tests/Browser/ride-booking-live.spec.mjs --max-failures=1
node node_modules/@playwright/test/cli.js test -c tmp/qa13-rides/playwright.config.cjs tests/Browser/ride-capacity.spec.cjs
node --test tests/Frontend/ridePricing.test.mjs tests/Frontend/rideLocations.test.mjs
php -d memory_limit=384M vendor/bin/phpunit --do-not-cache-result --no-coverage tests/Feature/RideAddressTest.php tests/Feature/RideMembershipAccessTest.php tests/Feature/RideFeatureTest.php tests/Feature/MobileRideApiTest.php tests/Feature/RidePricingFlowTest.php tests/Unit/RideSharingPhase38ContractTest.php
~~~

Die Termine wurden über die lokale API angelegt. Die verbundenen Prüfungen nutzten direkte Ortseingaben ohne Geocoding, keine externen Dienste und keine echte Push-Zustellung. Tablet und Smartphone waren emulierte Touch-Ansichten in Edge. Kein neuer Flutter-Lauf, kein Test auf physischen Geräten und kein Deployment.

## Runde 14 · Kostenänderung und Rückzug · 14.12.2026

**Stand.** Aktueller zentraler Arbeitsstand nach Runde 13. Windows, PHP 8.4.27, Node 26.13.1, eigener Vite-Teilbuild, Laravel mit synthetischem SQLite unter `tmp/qa14-shop` auf `127.0.0.1:44907`. Vier getrennte Sitzungen in Edge, deutsche Oberfläche, Europe/Berlin. Die Fahrt wurde über die lokale API angelegt. Anfragen, Zusage, Preisänderung, erneute Bestätigung und Ablehnung liefen in den Webformularen.

| Prüffall | Ergebnis |
| --- | --- |
| T43-01 | Bei drei Sitzen einschließlich Fahrer blieb nach der ersten Zusage ein Platz frei. Der Fahrer änderte 5,00 EUR auf 7,00 EUR. Bis zur erneuten ausdrücklichen Zustimmung standen alter und neuer Preis nebeneinander. Danach zeigte die API einen bestätigten Platz zu 700 Cent. Die Kostenhinweise verweisen auf die direkte Zahlung beim Fahrer. Kein Zahlungs- oder Checkout-POST im Browser. |
| T43-02 | Eine noch offene Anfrage zu 5,00 EUR war nach der Änderung für die Annahme gesperrt. Der direkte Freigabeversuch lieferte HTTP 422. Die Ablehnung zog die Anfrage zurück. Es blieb ein Platz frei. Ein weiteres Konto fragte zu 7,00 EUR an und erhielt den letzten Platz. |

[Playwright](../../tests/Browser/ride-booking-live.spec.mjs) bestand bei 1440 × 900, 768 × 1024 und 390 × 844 **3/3**. Die acht [Flutter-Widgettests](../../mobile/airmius_mobile/test/ride_pricing_test.dart) bestanden mit simuliertem Transport, darunter der neue Wechsel von 5,00 auf 7,00 EUR. Der einzige POST dieser Bestätigung galt der Preisversion 2. Der bisherige Währungswechsel blieb separat abgedeckt. `RidePricingFlowTest.php` ist in den 53 PHP-Tests aus [Modul 07](module-07.md) enthalten.

~~~powershell
node node_modules/@playwright/test/cli.js test -c tmp/qa14-shop/price.config.cjs tests/Browser/ride-booking-live.spec.mjs --grep T43 --max-failures=1 --output tmp/qa14-shop/price-results
dart "$env:FLUTTER_ROOT/bin/cache/flutter_tools.snapshot" --no-version-check test --no-pub --concurrency=1 --reporter=expanded test/ride_pricing_test.dart
~~~

Die Flutter-Ausführung erfolgte aus `mobile/airmius_mobile`. Keine Änderung am produktiven Mitfahrmodul, keine echte Zahlung, keine physischen Geräte. Der Lauf prüfte eine geordnete Folge von Anfragen. Gleichzeitige Datenbankschreibvorgänge aus T38-04 bleiben offen.

## Runde 16 · T38-04 · 14.12.2026

**Letzter Platz unter parallelen Schreibzugriffen.** Im zentralen Windows-Arbeitsbaum liefen Edge und Laravel auf `127.0.0.1:44913` mit der getrennten SQLite-Datei unter `tmp/qa15-nutrition`. In jeder Breite gab es zwei Mitfahrerkonten und zwei unabhängige Sitzungen desselben Fahrers. Der Fahrer legte über die lokale API ein Angebot mit zwei Sitzen einschließlich Fahrer an. Aus zwei Browsern gingen zur selben Zeit Anfragen mit verschiedenen Nachrichten ein. Beide Fahrerfenster gaben anschließend jeweils eine andere Anfrage gleichzeitig frei.

Die [Testhilfe](../../tests/Fixtures/browser_qa_capacity.php) wartet in beiden PHP-Prozessen nach dem ersten Lesen der Fahrt innerhalb der jeweiligen Transaktion. Erst nachdem beide Prozesse die Zeile gelesen haben, können sie weiterschreiben. Die [Spec](../../tests/Browser/event-ride-capacity-live.spec.mjs) prüft in beiden Phasen unterschiedliche Prozesskennungen und gegenseitige Bestätigung per Antwort-Header. Der Test lässt Datenbank, Sitzprüfung, Berechtigungen und Webformulare selbst arbeiten.

Vor der Korrektur scheiterte eine der konkurrierenden Anfragen mit HTTP 500 und SQLite-Fehler 5 `database is locked`. `RideService` lässt Laravel bei erkannten Datenbankkonflikten die gesamte Anfrage oder Freigabe mit höchstens fünf Versuchen neu prüfen. Damit entstanden zwei offene Anfragen und genau eine Zusage, keine freien Plätze und eine verbleibende Anfrage. Die zweite Freigabe war danach gesperrt. Der bestätigte Mitfahrer verließ die Fahrt. Daraufhin konnte der Fahrer den Platz an die wartende Person vergeben. Beide Konten zeigten danach die korrekte Zuordnung bei null freien Plätzen.

- Verbundene Browserprüfung **3/3 bestanden** bei 1440 × 900, 768 × 1024 Touch und 390 × 844 Touch. Nach der Korrektur der Punktevergabe bestanden T38-04 und T25-09 gemeinsam erneut mit 6/6. Die abschließende schreibgeschützte Kontrolle der acht Fahrten mit zwei Sitzen in der Testdatenbank fand keine Überbuchung. Der eigene lokale Vite-Teilbuild und der separate Server nutzten keine externen Dienste.
- PHP 8.4.27 mit PHPUnit 11.5.56, `APP_ENV=testing`, frische SQLite `:memory:`, **58 Tests mit 1.237 Assertions bestanden**. Die PHP-Startmeldungen zu den veralteten session.sid-Einstellungen bestanden fort.
- Die zentrale Flutter-Nachprüfung von `test/ride_pricing_test.dart` bestand mit acht Widgettests und lokalem Transport. Die Konkurrenzprüfung erfolgte mit echten Browseranfragen. Kein physisches Mobilgerät.

~~~powershell
node tmp/qa15-nutrition/build16.mjs
node node_modules/@playwright/test/cli.js test -c tmp/qa15-nutrition/capacity.config.cjs tests/Browser/event-ride-capacity-live.spec.mjs --grep T38-04
php -d memory_limit=384M vendor/bin/phpunit --do-not-cache-result --no-coverage tests/Feature/RideAddressTest.php tests/Feature/RideMembershipAccessTest.php tests/Feature/RideFeatureTest.php tests/Feature/MobileRideApiTest.php tests/Feature/RidePricingFlowTest.php tests/Unit/RideSharingPhase38ContractTest.php
~~~

Die Prüfkonfiguration ist lokal. Sie nutzt zwei PHP-Prozesse für die konkurrierenden Buchungen und einen dritten Prozess für die übrigen Seitenaufrufe. Der letzte Schritt vermeidet, dass die künstliche Wartephase eine unabhängige Aktualisierung des Online-Status blockiert, wie in einem Vorlauf passiert. Der Test belegt getrennte, überlappende Transaktionen unter SQLite. Die im Backlog genannte isolierte MariaDB-Prüfung mit InnoDB-Zeilensperren bleibt offen, da kein lokaler MariaDB-Server zur Verfügung stand.

Die gleiche Spec lässt sich im vorbereiteten zentralen Prüfaufbau mit `tmp/browser-qa` und synthetischer SQLite ausführen. In PowerShell dafür `$env:AIRMIUS_BROWSER_QA_CAPACITY = '1'` setzen und `node node_modules/@playwright/test/cli.js test tests/Browser/event-ride-capacity-live.spec.mjs --grep T38-04` aufrufen. Der Standardaufbau verwendet `127.0.0.1:43211`. Die PHP-Prüfhilfe verlangt den expliziten Modus und kontrolliert die realen Pfade. Die hier dokumentierten lokalen Ergebnisse stammen vom isolierten Aufbau auf 44913.
