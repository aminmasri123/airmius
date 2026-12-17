# T36-01 · Zuordnung von Routen zu Fachfällen

Runde 49 am 15.12.2026 im lokalen Arbeitsbaum unter Windows. [Das Inventar](../../tests/Fixtures/route_cases.csv) enthält jede registrierte HTTP-Methode mit Domain, unveränderter URI-Schablone, Routenname, Controlleraktion beziehungsweise Quelldatei der anonymen Funktion und mindestens einem Fachfall. Die Zuordnung ist ein Prüfauftrag. Sie bestätigt weder einen Rollenablauf noch die Ausführung der Controlleraktion.

## Ergebnis

Alle 1.850 Registrierungen des Testsystems haben eine Entscheidung. 1.681 verweisen nur auf Matrixfälle, 160 nur auf die ergänzenden Fälle am Ende dieser Notiz, neun auf beide. 383 verschiedene Matrixfälle und 50 Ergänzungen kommen vor. Die Liste ist keine Umkehrung der Matrix. Ein Gerätewechsel oder eine Tastaturprüfung kann mehrere Routen betreffen, ohne selbst einen Endpunkt zu haben.

[Der Inventartest](../../tests/Feature/RouteCaseInventoryTest.php) gleicht die registrierten Methoden einzeln gegen das Verzeichnis ab. Die Prüfung umfasst 1.819 Controllerverweise auf 1.604 öffentliche Methoden in 251 Klassen und 31 anonyme Funktionen. 1.058 Registrierungen liegen unter `api/`. In [Runde 47](runde-47.md) kamen Lesen und Bearbeiten von Kontaktanfragen im Web hinzu. In [Runde 46](runde-46.md) kamen sechs Registrierungen für Handelsberichte, Standorte, Kontoprüfungen und Vereinsauszahlungen hinzu. Runde 44 ergänzte den [Dateidownload in der App](shared-files-r44.md) mit getrennter Exportprüfung. In Runde 43 kamen drei Registrierungen für [persönliche Vereinsschlüssel](club-keys-r43.md) und fünf für [Profilaktionen](recommendations-app-r43.md) hinzu. Für die [externe Anmeldung](social-login-r42.md) ist der Codeaustausch der App hinzugekommen. Die neuen DELETE-Wege für Entwurfsanhänge gehören zu [T45-06](website-draft-access-r35.md). Ein neuer Pfad, ein anderes Ziel, eine fehlende Methode, eine doppelte Zuordnung oder ein unbekanntes Fallkürzel lässt den Test fehlschlagen. Bei anonymen Funktionen wird die Quelldatei geprüft. Inhaltsänderungen einer Funktion erfordern weiter eine fachliche Sichtung.

Für die Zuordnung wurden die konkrete Aktion, Parameter und Bedienaufgabe berücksichtigt. Beispielsweise verweisen `TrainingController@index` für die Planansicht, Neuanlage und KI-Erstellung auf T09-03, T15-03 und T09-11. Zwei Genehmigungen desselben Controllers für Trainer und Sponsoren gehören zu T33-08 und R30-07. Beim lokalen Dateizugriff gehört GET zum Download T36-15 und PUT zum signierten Upload R30-04. Die Zuordnung wird direkt pro Methode gepflegt, es gibt keine automatische Vergabe nach Pfadpräfix. HEAD übernimmt den fachlichen Gegenstand von GET mit eigenem Prüfauftrag für Zugriffsentscheidung, Header und leeren Antwortkörper. Seine Messung ist separat.

## Gemessene Anfragen

Die [Messliste](../../tests/Fixtures/route_observations.csv) hat dieselben Schlüssel aus Methode, Domain und URI wie das Inventar. `Anfragen = 0` zeigt alle bisher unbeobachteten Kombinationen. Bei Treffern nennt sie die verschiedenen Statuscodes, einen tatsächlich beobachteten Beispielstatus und eine passende PHPUnit-Methode. Das Beispiel wird nach Statuscode und Testname sortiert ausgewählt. Namen und URI-Schablonen in den Tests dienen nicht als Beleg.

| Methode | Registriert | Beobachtet | Ohne Beobachtung |
| --- | ---: | ---: | ---: |
| GET | 545 | 503 | 42 |
| HEAD | 545 | 7 | 538 |
| POST | 772 | 660 | 112 |
| PUT | 262 | 228 | 34 |
| DELETE | 207 | 168 | 39 |
| PATCH | 69 | 64 | 5 |
| OPTIONS | 8 | 8 | 0 |
| Gesamt | 2.408 | 1.638 | 770 |

- 25.622 zugeordnete Anfragen in bestandenen Tests. 1.618 Registrierungen mit mindestens einer beobachteten Methode, davon 1.122 mit sämtlichen Methoden. 232 Registrierungen ohne Beobachtung, 496 nur teilweise. 1.446 der 1.604 verschiedenen Controlleraktionen waren Ziel einer zugeordneten Anfrage.
- 1.294 Methoden mit mindestens einer 2xx-Antwort, 304 mit 3xx ohne 2xx, 40 ausschließlich mit 4xx oder 5xx. Zu Letzteren zählt etwa `DELETE admin/badges/{badge}` mit 422. Bei `GET admin/members/{user}/edit` liegen jetzt die erlaubte Ansicht und eine Ablehnung vor. Ein Treffer kann schon bei der Middleware enden. Auch ein 2xx bestätigt keine vollständige Ausführung der fachlichen Schritte.
- Wie in Runde 48 gibt es für jedes im Verzeichnis geführte Fallkürzel mindestens eine zugeordnete Anfrage. Runde 42 belegte die [Anmeldung mit simuliertem Anbieter](social-login-r42.md), [Broadcast-Anmeldung und Sofortversand](chat-scheduled-r42.md), der [Produktimport](product-import-r42.md) und die [Empfehlungen](profile-recommendations-r42.md). Die Anfragen erfassen einen Ausschnitt der jeweiligen Bedienwege. Ein echter Anbieterkontakt steht bei T01-14 noch aus.
- [Der Beobachter](../../scripts/qa-route-observer.php) registriert nach dem Testaufbau einen Listener für `RequestHandled` und schreibt nur beim PHPUnit-Ereignis `Passed`. Gespeichert werden Testname, logische HTTP-Methode, Domain, URI-Schablone, Routenname, Ziel, Antwortstatus und bei Inertia der Name der vorhandenen Seitenkomponente. Keine konkreten Parameter, Nutzdaten oder Zugangsdaten. Die Zuordnung der Antwort ist kein Beleg, dass ein Test genau diese Antwort fachlich bewertet. Eine fehlende Beobachtung kann auch durch eine abgefangene Anfrage, früh antwortende Middleware oder deaktivierte Ereignisse entstehen.
- [Die Auswertung](../../scripts/qa-route-report.php) vergleicht den Namen und das Ziel zusätzlich zum vollständigen Schlüssel. Zwei nur in Tests registrierte Hilfsrouten aus `MobileApiContractTest` und `SupportInboxNotificationTest` wurden separat gezählt und ausgeschlossen. Anders als beim statischen Textvergleich aus Runde 24 wird kein gleichnamiger Pfad als Aufruf gewertet.

## Durchführung und Grenzen

Laravel 12, PHP 8.4.27, PHPUnit 11.5.56, SQLite im Arbeitsspeicher, keine echten Dienste oder versendeten Nachrichten. [Acht ergänzende Funktionstests](../../tests/Feature/RouteMethodExamplesTest.php) prüfen die Auswahl und Rücknahme des Vereins einschließlich fremdem Verein, kontoabhängige Terminfilter, eine private Routenanalyse, sechs OPTIONS-Routen mit getrennten CORS-Gegenproben, beide alten Weiterleitungen für je sieben Methoden, das Erneuern des Checkout-Tokens, den ablaufenden Uploadlink mit Fake Storage sowie Einladungszahlen, Warnungen und Präsenz zweier Konten. Nur die Tokenausgabe wurde geprüft, kein echter Checkout. Die Vorabprüfung mit CORS-Header kann bereits vor dem Routing enden. Eine zusätzliche Anfrage ohne diesen Header prüft jede der sechs expliziten OPTIONS-Registrierungen.

Runde 49 verwendet den gesamten Abschlusslauf mit sechs Prozessen und je einer eigenen Testdatenbank. [Der Parallelstarter](../../scripts/qa-php-parallel.php) akzeptiert nach der Zahl der Prozesse `--observe-routes`. Von 4.596 erfassten Tests bestanden 4.592, vier wurden aufgrund der Konfiguration übersprungen. 122.518 Zusicherungen. Die vier Sonderfälle bestanden separat mit neun Zusicherungen und sind nicht in der Routenmessung enthalten. Gegenüber Runde 48 wurden 126 weitere Anfragen und zwei zusätzlich beobachtete Methodenkombinationen gezählt. Keine zuvor beobachtete Kombination entfiel. Die Zahlen oben beziehen sich ausschließlich auf diesen Abschlusslauf. Die tatsächlich gelieferten [Webansichten](ui-coverage-followup.md) sind getrennt zugeordnet.

Für die Wiederholung im isolierten Arbeitsbaum mit lokaler SMTP-Testumgebung die Testvariablen wie unten setzen und `php scripts/qa-php-parallel.php 6 --observe-routes` ausführen. Nach einem erfolgreichen Lauf die sechs Dateien `tmp/routes-observed-phpunit-<Laufkennung>-0.jsonl` bis `-5.jsonl` gemeinsam als einzelne Pfade an `php -d display_errors=stderr scripts/qa-route-report.php` übergeben. Die Ausgabe enthält die CSV-Tabelle, die Fehlerausgabe die Zählwerte.

### Historische Messung aus Runde 30

Der erste Messlauf umfasste 4.059 Tests und 97.632 Assertions mit sechs Fehlern, einer Beobachterwarnung und vier übersprungenen Tests. Die isolierte Ausführung lief während paralleler Änderungen. Sie ist kein grüner Gesamtlauf. Ausgenommen waren die acht unten im Aufruf genannten Gruppen zu Transport, Backup, externen Diensten, Betriebs- und Datenbankprüfungen. Drei Jetstream-Token-Tests übersprangen bei deaktivierter Funktion, ein Registrierungstest setzt deaktivierte Registrierung voraus. Die Bedingungen wurden separat mit `--display-skipped` bestätigt.

- Nach Änderungen an Ereignisübersetzungen, Terminvalidierung und dem Quelltextvertrag der Delegation sowie korrekter Zuordnung des Fake-Upload-Datenträgers bestanden `LocalizationIntegrityTest`, `MobileClubAccessManagementSourceTest`, `ServerLocalizationContractTest` und `SponsorProfileParityTest` gemeinsam mit 25 Tests und 1.806 Assertions. Die anfängliche Vorgabe `FILESYSTEM_DISK=local` ohne separates `UPLOAD_DISK=public` hatte die Sponsorprüfung auf den falschen Testdatenträger gelenkt.
- Die Warnung betraf den abweichenden Namen einer zweiten SQLite-Verbindung in `WebsiteProjectFileRetentionTest`. Der Beobachter prüft jetzt unabhängig vom Namen Treiber, Arbeitsspeicher und leere DB-URL. Nachtest zusammen mit Inventar und den acht neuen Funktionstests erfolgreich, 10 Tests und 11.720 Assertions, überwiegend Strukturprüfungen.
- Für den Messstand wurden nur die bestandenen Aufrufe des ersten Durchlaufs, ein selektiver Nachlauf mit vier korrigierten Tests und dem zusätzlichen Test zur Empfängersprache sowie die neuen Beispiele und die acht Anfragen des Systemdesign-Tests zusammengeführt. Vollständige Wiederholungen derselben Tests wurden nicht addiert. Die beiden Fehler aus `Wcag22AccessibilityContractTest` betrafen statische Nachweise zur Beschriftung der Auszahlungsmethode. Nach Anpassung des Vertrags, der Beschriftungen und der Sprachdateien bestanden `Wcag22AccessibilityContractTest` und `SystemDesignSettingsTest` gemeinsam mit 22 Tests und 346 Assertions.
- Der abschließende gemeinsame Lauf der neun betroffenen Dateien mit dem aktuellen Beobachter bestand mit 57 Tests und 13.877 Assertions. Alle sechs Fehler und die Warnung wurden gezielt nachgeprüft. Der gesamte erste Testkorpus wurde danach nicht erneut ausgeführt.

### Teilmessung aus Runde 30 lokal wiederholen

In der Projektwurzel mit installiertem PHP und lokalen Abhängigkeiten ausführen. Die Umgebungsprüfung verlangt eine isolierte Testdatenbank und eigenen Testbezeichner. Pro Durchlauf entsteht eine neue Datei unter `tmp`. Die Befehle messen den jeweils aktuellen Quellstand einschließlich der inzwischen hinzugefügten Tests. Die aktuelle Messung kann daher von der Momentaufnahme abweichen.

```powershell
$env:APP_ENV='testing'
$env:APP_URL='http://localhost'
$env:APP_KEY='base64:' + [Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
$env:DB_URL=''
$env:MAIL_MAILER='array'
$env:QUEUE_CONNECTION='sync'
$env:SESSION_DRIVER='array'
$env:CACHE_STORE='array'
$env:BROADCAST_CONNECTION='null'
$env:FILESYSTEM_DISK='local'
$env:UPLOAD_DISK='public'
$env:PRIVATE_UPLOAD_DISK='public'
$env:TEST_TOKEN='routen-' + [guid]::NewGuid().ToString('N')
if (Test-Path bootstrap/cache/config.php) { throw 'Konfigurationscache prüfen' }
php vendor/phpunit/phpunit/phpunit --do-not-cache-result --bootstrap scripts/qa-route-observer.php tests/Feature/RouteCaseInventoryTest.php tests/Feature/RouteMethodExamplesTest.php tests/Feature/WebsiteProjectFileRetentionTest.php tests/Feature/SystemDesignSettingsTest.php tests/Feature/Wcag22AccessibilityContractTest.php tests/Feature/LocalizationIntegrityTest.php tests/Feature/MobileClubAccessManagementSourceTest.php tests/Feature/ServerLocalizationContractTest.php tests/Feature/SponsorProfileParityTest.php
$env:TEST_TOKEN='routen-' + [guid]::NewGuid().ToString('N')
php -d memory_limit=1024M vendor/phpunit/phpunit/phpunit --do-not-cache-result --bootstrap scripts/qa-route-observer.php --testsuite Feature --filter '^(?!.*(?:LocalSmtpTransportIntegrationTest|DatabaseBackupRestoreTest|StagingHttpDeliveryAuditTest|ProviderSmokeReadinessTest|CrossDeviceReadinessTest|ReleasePreflightTest|OperationsMonitoringTest|DatabaseQueryPlanAuditTest))'
php -d display_errors=stderr scripts/qa-route-report.php "tmp/routes-observed-$env:TEST_TOKEN.jsonl" > tmp/route-report.csv
```

Die Auswertung akzeptiert auch mehrere getrennte Beobachtungsdateien unter `tmp` und schreibt die Zusammenfassung auf den Fehlerausgabekanal. Überlappende Läufe erhöhen die Zahl der Anfragen und sollten getrennt ausgewertet werden.


## Ergänzende Prüfaufträge

Die T-Nummern bezeichnen bestehende Fälle der [Prüfmatrix](airmius-web-pruefmatrix.csv). Die folgenden R30-Nummern ergänzen die Zuordnung für einzelne Aktionen, die dort nicht hinreichend beschrieben sind. Alle werden als Prüfauftrag geführt, unabhängig vom Ergebnis einzelner HTTP-Anfragen. Je registrierter Methode sind die betreffenden Einzelschritte für die angegebene Route mit synthetischen Testdaten durchzuführen.

| Fall | Thema | Vorgehen | Erwartung |
| --- | --- | --- | --- |
| R30-01 | E-Mail-Wechsel | Mitglied bestätigt einen eigenen Adresswechsel und öffnet dann den alten oder fremden Link. | Nur die bestätigte Adresse gehört zum richtigen Konto. Der Link ist nicht wiederverwendbar. |
| R30-02 | CORS-Vorabfragen | Vor den benannten Team- und Mitgliederaktionen sowie einer API-Anfrage OPTIONS mit erlaubter und fremder Herkunft senden. | Keine fachliche Änderung. Nur freigegebene Herkunft erhält nutzbare CORS-Header. |
| R30-03 | Sitzungsschutz beim Checkout | Gast bezieht das Sitzungscookie, Mitglied erneuert vor Checkout den Formularschutz und sendet mit veraltetem Token. | Der alte Token löst keine Bestellung aus. Die aktuelle Sitzung kann fortfahren. |
| R30-04 | Zeitlich erlaubter Dateiupload | Mit gültiger lokaler Uploadsignatur eine Testdatei hochladen, abgelaufenen oder für ein anderes Ziel bestimmten Link vergleichen. | Nur das für Link und Ziel erlaubte Schreiben gelingt. Kein öffentlicher Schreibzugriff. |
| R30-05 | Selbstverwaltung beim Aboanbieter | Abonnent fordert den Portalzugang mit lokalem Anbieter-Dummy an. Ohne eigenes Abo wiederholen. | Portalzugang ist an den passenden Kunden gebunden. Ausfall lässt den Abozustand unverändert. |
| R30-06 | Vereinsshop und Abwicklung | Shopverantwortlicher hinterlegt das Empfängerkonto und meldet eine Bestellposition als erfüllt. Fremden Verein und Wiederholung prüfen. | Vertrag, Position und Abrechnung bleiben beim richtigen Verein. Keine doppelte Erfüllung. |
| R30-07 | Sponsorenrolle | Nutzer stellt und widerruft einen Firmenantrag. Admin prüft einen zweiten Antrag und nimmt an oder lehnt ab. | Unternehmensangaben sind Pflicht. Nur die genehmigte Person erhält die Rolle. |
| R30-08 | Vereinswerbung | Zuständiger öffnet Werbeübersicht für A, wechselt zu B und vergleicht Buchungen und Kennzahlen. | Der sichtbare Bestand entspricht jeweils den zugänglichen Vereinsdaten. |
| R30-09 | Produktimport | Anbieter lädt Vorlage, importiert eigene Artikel mit gültiger und fehlerhafter Zeile und prüft das Ergebnis beim zweiten Anbieter. | Zeilenfehler nachvollziehbar. Fremde Artikel unverändert. |
| R30-10 | Geplante Adminnachricht | Admin prüft Empfängervorschau, plant die Nachricht und nimmt sie vor Fälligkeit zurück. | Vorschau, Planung und Storno betreffen dieselben Empfänger. Keine Zustellung nach Rücknahme. |
| R30-11 | Support-Postfach | Anfragende ändern Sichtbarkeit und Postfacheinstellungen, ziehen ein Ticket zurück und versuchen erneut zu antworten. | Nur eigene Ansicht ändert sich. Zurückgezogenes Ticket ist geschlossen und nimmt keine weitere Antwort an. |
| R30-12 | Rückfrage zur Rechnung | Mitglied stellt zur eigenen Rechnung eine Rückfrage, wiederholt vom fremden Konto und prüft den Empfänger. | Die zuständige Stelle erhält genau den passenden Rechnungsbezug. Kein Zugriff für Dritte. |
| R30-13 | Schreibstatus im Chat | Teilnehmer meldet Schreibbeginn und Ende, nach Austritt erneut senden. | Nur Gesprächsmitglieder erhalten den Status. Keine Chatnachricht entsteht. |
| R30-14 | Geplante Chatnachricht | Verfasser sendet einen geplanten Beitrag sofort. Wiederholung und fremdes Konto vergleichen. | Höchstens eine Zustellung, kein späterer Zweitversand. |
| R30-15 | Ersatzrechnung | Finanzrolle erzeugt für eine stornierte Rechnung Ersatz, wiederholt und versucht dasselbe für eine aktive Rechnung. | Original und Ersatz bleiben unterscheidbar. Keine doppelte Forderung. |
| R30-16 | Wettkampfstruktur | Planer legt einen Wettkampf mit Komponenten an, ändert ihn und entfernt eine Komponente. Vereinsfremde Ansicht vergleichen. | Änderungen erscheinen nur in diesem Wettkampf. Fremde Komponenten werden abgewiesen. |
| R30-17 | Spielplan und Turnier | Planer erfasst Begegnungen, ändert ein Ergebnis und lädt Turnierübersicht und Spielplan erneut. | Spiel, Gegner und Ergebnis bleiben einander richtig zugeordnet. Andere Turniere unverändert. |
| R30-18 | Löscharchiv | Berechtigte Person exportiert Vereinsfinanzen und bestätigt den Archivschritt. Fremden oder noch nicht erreichten Vorgang prüfen. | Nur der berechtigte Vereinsvorgang wird fortgesetzt. Export allein hebt keine Löschsperre auf. |
| R30-19 | Konten und Umbuchung | Kassenwart legt zwei Konten an. Dieselbe Umbuchung zweimal und dann mit geändertem Betrag unter gleichem Schlüssel senden. | Ein zusammengehöriges Buchungspaar, unveränderte Gesamtsumme und kein vereinsfremdes Konto. |
| R30-20 | Stellenverwaltung | Redakteur erstellt Stellenentwurf, versucht Veröffentlichung ohne Publikationsrecht. Freigabeberechtigter bearbeitet, veröffentlicht und entfernt die Stelle. | Entwürfe sind nicht öffentlich. Fremde Vereine können sie nicht ändern. |
| R30-21 | Newsletter-Versandkontrolle | Verantwortlicher startet Testversand, liest den Laufstatus und vergleicht mit der Empfängerliste nach Abmeldung. | Die zuständige Rolle sieht nur ihren Lauf. Abgemeldete empfangen keinen neuen Versand. |
| R30-22 | Länderkatalog | Systemverwaltung ergänzt einen Länder-Code mit Sprachfassungen. Voreingestellten Code und Änderung ohne Systemrecht prüfen. | Code ist normalisiert und sichtbar. Geschützte Einträge bleiben unverändert. |
| R30-23 | Tagesübersicht und Motivation | Sportler konfiguriert die Übersicht und erfasst eine Tagesaufgabe. Tagesstatistik, Vorschläge und zweites Konto vergleichen. | Nur eigene Werte und Einstellungen erscheinen. Neue Anmeldung erhält die Auswahl. |
| R30-24 | Familienkalender | Sorgeberechtigte erstellen und verschieben einen Termin, Eingeladene antworten. Fremde Familie und Löschung prüfen. | Eintrag und Antwort sind nur dem richtigen Familienkreis zugeordnet. |
| R30-25 | Öffentliche Zertifikatsprüfung | Gast öffnet gültigen und unbekannten Prüfnachweis per Webseite und JSON. | Gleiche Gültigkeitsentscheidung in beiden Ausgaben. Keine internen Teilnehmerdaten. |
| R30-26 | Antrag als Kursanbieter | Person stellt eigenen oder berechtigten Vereinsantrag, beantwortet Rückfrage und vergleicht aus einem fremden Konto. | Vereinsantrag setzt Zuständigkeit voraus. Nur Beteiligte lesen oder beantworten ihn. |
| R30-27 | Routenanalyse | Sportler öffnet die Analyse seiner Route und einer nicht öffentlich geteilten fremden Route. | Kennzahlen beziehen sich auf die gewählte Route, fremde private Strecke bleibt verborgen. |
| R30-28 | Sicherheitsübersicht | Person mit einer eigenen Kontowarnung ruft ihre Sicherheitsübersicht auf. Unbeteiligtes Konto vergleichen. | Risikofaktoren und Hinweise gehören zum jeweiligen Konto. |
| R30-29 | Einladungsstatistik | Eine eigene Freundes- und Teameinladung annehmen lassen. Zähler und persönlichen Teilungslink mit einem zweiten Nutzer vergleichen. | Annahmen und Quoten beruhen nur auf eigenen versandten Einladungen. |
| R30-30 | Sponsorenteam | Eigentümer lädt Person ein. Annahme oder Ablehnung, Rollenänderung, Eigentümerwechsel und Entfernung prüfen. | Eine Einladung erteilt keine vorzeitigen Rechte. Vorherige Rechte entfallen nach Übergabe oder Entfernung. |
| R30-31 | Sportanbieter vorschlagen | Sportler beantragt eine noch nicht angebotene Integration und prüft unvollständige Angaben. | Vorschlag nachvollziehbar. Es entsteht keine aktive Verbindung und kein Token. |
| R30-32 | GPX-Austausch | Sportler importiert eine synthetische GPX-Datei als Route oder Track und exportiert erneut. Defekte Datei und privaten Fremdexport prüfen. | Geometrie und Eigentümer stimmen. Kein fremder Standortverlauf. |
| R30-33 | Talentsuche | Scout sucht Sportprofile nach Fachmerkmalen. Person entzieht die Sichtbarkeit, Suche wiederholen. | Treffer passen zum Filter und berücksichtigen die geänderte Sichtbarkeit. |
| R30-34 | Saisonplanung | Trainer legt Saisonentwurf mit Terminen an, veröffentlicht und ändert ihn. Spieler und fremdes Team vergleichen. | Nur zugängliche Pläne und Termine sichtbar. Spieler dürfen keine Planung ändern. |
| R30-35 | Auswertung von Trainingsplänen | Trainer filtert Woche, Plan und offene Protokolle, gibt Rückmeldung und lädt neu. | Rückmeldung erreicht den richtigen Sportler. Ohne Zuständigkeit keine Einsicht. |
| R30-36 | Rücktritt als Trainer | Trainer bestätigt Rücktritt für ein Team und prüft seine weiteren Teams. Globalen Rücktritt separat prüfen. | Teamrücktritt erhält die Mitgliedschaft als Spieler. Unbeteiligte Teams bleiben unverändert. |
| R30-37 | Terminchat | Berechtigte Person öffnet den Chat aus dem Termin zweimal. Außenstehende Person prüft denselben Einstieg. | Nur der berechtigte Kreis gelangt zum zugehörigen Gespräch. Kein unbeabsichtigtes Duplikat. |
| R30-38 | Sportempfehlungen | Kontakt empfiehlt ein Profil oder bestätigt eine Fähigkeit. Profilinhaber entscheidet über die Empfehlung. | Nur autorisierte Änderungen erscheinen am richtigen Profil. Ablehnung bleibt wirksam. |
| R30-39 | Erneute Passwortbestätigung | Angemeldete Person bestätigt das Passwort zunächst falsch und dann korrekt. Bestätigungsstatus in zweiter Sitzung prüfen. | Nur die richtige Sitzung erhält den zeitlich begrenzten Bestätigungsstatus. |
| R30-40 | Präsenzstatus | Person wechselt von online auf Training, sendet einen ungültigen Wert und prüft den Status beim zweiten Konto. | Nur zulässige Werte ändern den eigenen Status. |
| R30-41 | Teamalltag | Mitglied öffnet die Tagesübersicht eines Teams und versucht die eines fremden Teams. | Nur erlaubte Teamtermine und Aufgaben erscheinen. |
| R30-42 | Weiterleitungen mit mehreren Methoden | Nutzer besucht den alten Preislink, Person mit Verwaltungsrecht die frühere Inaktivitätsliste. Alle registrierten Methoden einzeln ohne automatisches Folgen prüfen. | Nur das vorgesehene Ziel oder eine Zugriffssperre. Keine Fachmutation durch die Weiterleitung. |
| R30-43 | Teilnahmebestätigung | Kursanbieter lädt eigenes Logo hoch, erstellt Teilnahmebestätigung und versucht eine Einschreibung eines fremden Kurses. | Bestätigung gehört zum richtigen Kurs und Teilnehmer. Kein fremdes Logo oder unzulässiger Nachweis. |
| R30-44 | Kursduplikat | Anbieter dupliziert eigenen Kurs, bearbeitet die Kopie und vergleicht Einschreibungen und Veröffentlichungszustand. | Original bleibt unverändert. Kein ungefragtes Kopieren personenbezogener Teilnehmerdaten. |
| R30-45 | Zusatzoption buchen | Berechtigte Person bestellt eine kostenpflichtige Zusatzoption mit lokaler Zahlungssimulation. Abbruch und Wiederholung prüfen. | Freischaltung richtet sich nach Zahlungsstatus und Zielkonto. |
| R30-46 | Kontaktanfrage bearbeiten | Admin ändert Bearbeitungsstand einer öffentlichen Anfrage. Normalnutzer und zweite Anfrage gegenprüfen. | Nur die gewählte Anfrage ändert sich. Keine fremden Kontaktdaten. |
| R30-47 | Projekte und Kostenstellen | Finanzrolle legt Referenz an und ordnet sie einer Buchung zu. Fremde Kostenstelle und doppelte Kennung prüfen. | Zuordnung und Eindeutigkeit gelten im passenden Verein. |
| R30-48 | Mitgliederportal | Mitglied öffnet Übersicht, blättert in einer Detailrubrik und wiederholt den Aufruf unter einem zweiten Konto. | Details und Summen passen zum jeweiligen Mitglied. Keine fremden Belege. |
| R30-49 | Vereinseigene Sponsoren | Vereinsverantwortlicher legt Partner für A an, ändert und entfernt ihn. Zugriffe über Verein B prüfen. | Nur der betroffene Vereinsbestand ändert sich. Keine Änderung einer fremden Partnerschaft. |
| R30-50 | Terminfilter als Vorgabe | Person speichert Standardfilter, öffnet den Kalender neu und prüft ein anderes Konto. | Die neue Vorgabe wirkt nur auf den eigenen Kalender. |
| R30-51 | Trainerrollenwiderruf | Plattformadmin widerruft einen freigegebenen Trainerantrag mit Begründung. Fehlende Begründung, Wiederholung, Antragsteller und zweites Konto gegenprüfen. | Nur ein Plattformadmin mit `system.manage` widerruft Traineranträge; Sponsor-Anträge bleiben unberührt. Die Rolle entfällt nur ohne weiteren freigegebenen Trainerantrag; Begründung und Benachrichtigung gehören zum richtigen Konto. |
