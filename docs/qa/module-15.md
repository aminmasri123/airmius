# Modul 15 – Sponsoring und Werbung

## 15.12.2026 · Runde 46 · Werbestatistik

[Anzeigenbericht](ad-report-r46.md) und Diagnose folgen derselben Kampagnenseite. Die Berechnung verwendet die vergangene Tageszeit. [Flutter-Menü mit Laravel geprüft](runde-46.md).

## 15.12.2026 · Runde 41 · Inhaber und Prüfentscheidung

[Teamzugänge](sponsor-team-r41.md) für beide Routengruppen sowie die Rollensteuerung in Vue und Flutter geprüft. Zugang und Einladung folgen der Kontozuordnung. Die Übergabe erfordert den tatsächlichen Inhaber. Eine zuvor geladene Rolle kann die Übergabe nicht überschreiben.

## 15.12.2026 · Runde 39 · Zusätzliche Prüfungen

App-Verweise öffnen den richtigen Sponsorantrag. Freigabe und Bestätigung der Organisation wurden mit der Webentscheidung für dieselbe Person abgeglichen. [Nachweis](admin-lists-r39.md).

## 15.12.2026 · Runde 35 · Aufträge im Sponsoring

Liste und Zähler berücksichtigen bei Websiteprojekten die aktuellen Vereinsrechte. Ohne Projektzuständigkeit sieht eine globale Sponsoringrolle weder die fremden Entwürfe noch die eingereichten Aufträge. Eine berechtigte Plattformverwaltung sieht die eingereichten Aufträge. [Gegenproben](website-draft-access-r35.md).

## 15.12.2026 · Runde 33 · Nachprüfung

Die [Sponsorenverwaltung](sponsor-list-followup.md) erreicht in Web und App über 500 Datensätze. Der Sponsoreditor ist mit vier Sprachen geprüft.

## 15.12.2026 · Runde 28 · Logos und gezielter Vertragsabruf

[Logos in Verzeichnis, Profil und Kampagne](sponsor-logo-visibility.md) belegt helle und dunkle Varianten, ein fehlendes Bild und den Rückfall auf das Hauptlogo. Der gemeinsame Browser-Testserver liefert die synthetischen Profilbilder der Sponsoren aus seinem isolierten Speicher aus. Eine ältere Partnerschaft ist auch außerhalb der ersten 50 Verträge abrufbar. Die Prüfung umfasst den 51. Vertrag und den Verlust einer Mitgliedschaft über API und Webcontroller. Der Benachrichtigungsklick mit 51 Verträgen im Browser steht noch aus.

## 15.12.2026 · Runde 27 · Antwort auf die Partnerschaftsanfrage

Annahme und Ablehnung wurden in [Web und App](sponsor-reply-handoff.md) aus der Benachrichtigung heraus geprüft. Die aktive Partnerschaft an Position sieben und ihr Antworttext sind erreichbar. Der gezielte Aufruf ist derzeit auf die 50 jüngsten geladenen Verträge begrenzt. Ausstehende und abgelehnte Mitglieder bleiben beim Versand außen vor.

14.12.2026, Windows, c7b9165e1 mit lokalem Diff. Synthetische Daten, keine externen Aktionen.

## Partneranfragen

Im Sponsorverzeichnis unter „Profil ansehen“ und im Flutter-Sponsorprofil blieben Betreff und Nachricht beim Vereinswechsel erhalten. Die serverseitige Berechtigungsprüfung erkennt den falschen Absender nicht, wenn dieselbe Person beide Vereine verwalten darf. Die Formulare merken sich die Texte jetzt im Arbeitsspeicher je Verein und stellen sie beim Rückwechsel wieder her. Beim Wechsel verschwinden alte Fehler. Die Vereinsauswahl ist während des Sendens gesperrt. Flutter leert gesendete Texte und begrenzt lange Vereinsnamen im Auswahlfeld.

## Ausgeführte Prüfungen

PHP 8.4.27, PHPUnit 11.5.56, lokale Kopie der Abhängigkeiten bei identischer composer.lock, APP_ENV testing, SQLite :memory:, Mail und Cache array. Jeweils `php -d memory_limit=512M vendor/bin/phpunit` mit folgenden Dateien unter tests/Feature, sofern nicht anders angegeben.

- Lauf 1 bestand 64 Tests mit 930 Assertions. SponsorInquiryFlowTest.php, SponsorDeliverableManagementTest.php, WebsiteProjectCollaborationTest.php, SponsorContractFileTest.php, SponsorOrganizationWorkspaceTest.php, SponsorProfileParityTest.php, AgencyAdsOptimizationContractTest.php, AdDeliveryPlacementTest.php, WebsiteProjectTest.php und ClubSponsorPartnershipReviewTest.php. Der erste Versuch mit 128 MB brach bei der Dateitypprüfung ab.
- Lauf 2 bestand 37 Tests mit 907 Assertions. AdDeliveryPlacementTest.php einschließlich des neuen Klicktests, MinorSafetyConceptTest.php, SponsorAgencyWorkspaceContractTest.php, tests/Unit/SponsorCampaignMobileReadinessContractTest.php, tests/Unit/SponsorCampaignWebReadinessContractTest.php und SponsorModuleGapMatrixContractTest.php. Neun Wiederholungen aus Lauf 1. Im neuen Test müssen die Authentifizierungssitzungen vor jedem Kontowechsel zurückgesetzt werden, sonst entsteht ein 403 durch ein fremdes Auslieferungstoken.
- Im Ordner mobile/airmius_mobile bestand `flutter --no-version-check test --no-pub --concurrency=1 test/sponsor_inquiry_draft_test.dart test/sponsor_profile_review_navigation_test.dart test/sponsor_contract_client_test.dart test/sponsor_profile_test.dart` mit 31 Tests. Offline-Paketauflösung mit process 5.0.5 und webdriver 3.1.0 aus dem Cache. Lockdatei wiederhergestellt. Windows meldete fehlende Symlink-Unterstützung für Plugins. Widget-Tests liefen, kein Gerätebuild.
- Chromium über Playwright mit lokal kompiliertem Guest/Sponsors.vue und Inertia useForm. Navigation, Anzeigenkomponente, Übersetzung, Theme und Routing simuliert, ohne produktives Stylesheet. Bei 1280, 768 und 340 Pixeln (zuletzt RTL) Profil per Enter geöffnet, beide Felder für Alpha befüllt, per Pfeiltaste Beta gewählt, leere Felder geprüft, Beta-Betreff eingegeben, zurück zu Alpha und beide Texte verglichen. Alle drei Durchgänge bestanden. Flutter-Widgettest bei 340 Pixeln, RTL und Textfaktor 1,4 bestand ebenfalls.

## Abdeckung und Grenzen

| Fälle | Nachweis und verbleibende Arbeit |
| --- | --- |
| T29-01 bis 06, T47-01/02 | Profil, Prüfung, Partnerschaft, Anfrage, Doppelversand, Antwort, fremder Verein, Vertragsdateien und Leistungsnachweise in getrennten Tests. Keine vollständige geräteübergreifende Freigabe oder visuelle Logoabnahme. |
| T29-07 bis 12, T47-03/04 | Kampagnenverträge, Laufzeitgrenzen, Platzierungen, Klicks, anonyme Conversion, Budget, Ziel-URL, Agenturanfrage und Organisationsgrenzen. Neuer API-Test prüft anonymen Klick trotz gesetzter Messoption bei 14 Jahren sowie Widerruf zwischen Auslieferung und Klick bei 25 Jahren. Kein Nachweis für alle Altersstufen oder alle Personalisierungswege. CRM-Stufen, Assetwechsel und Kampagnenfreigabe in beiden Oberflächen offen. |
| T45-06 | Laravel prüft Entwürfe, mehrere Anhänge, Wiederholung und verweigerten Download. Mobiler Dateiauswahldialog und Gerätewechsel offen. |
| T37-11, T34, T35, T46 | Teilprüfungen zu Rollen, Eingaben, schmalen Ansichten, Tastatur und RTL. Durchgehende Reise mit Modulwechsel, Lade-, Leer- und Fehlerzustände, Abbruch, Neustart und echte Geräte offen. Keine vollständige Matrixfreigabe. |

## Runde 19 am 14.12.2026

Lokaler Arbeitsstand auf Windows. Edge mit Playwright bei 1440 × 900, 768 × 1024 und 390 × 844. Die getrennten Browserkontexte meldeten sich über das Anmeldeformular an, das Prüfkonto zusätzlich mit einem Wiederherstellungscode und Passwortbestätigung. Nur synthetische Daten in der isolierten Laravel-SQLite unter `tmp/qa15-learning` auf `127.0.0.1:44916`. Der Browser blockierte fremde Ziele und WebSockets. Vite baute die benötigten Seiten isoliert. Keine echte Zahlung, kein Versand und kein Produktivzugriff.

### Bestätigte Fehler und Korrekturen

- T29-01/02. Nach zwei gültigen Uploads überschrieb das Speichern des Webprofils beide neuen Varianten mit leeren Feldern. Das Formular verwendet nun die bestätigten Uploadwerte und sperrt konkurrierende Speicheraktionen. Bei identisch zurückgesendeter URL bleibt der serverseitige Dateipfad erhalten. Die API behält auch ausgelassene Varianten bei. Flutter weist eine Logo-URL ohne Host vor dem Speichern zurück.
- T29-07. Die Commerce-Seite für Kampagnen blieb nach dem Öffnen leer. Die Browserkonsole meldete `tAuto is not a function` am Budgetfeld. Auf der Seite fehlte die Übersetzungsfunktion für 21 Beschriftungen, darunter Budget, Anzeigengruppen und Produktfelder. Sie verwendet nun das vorhandene Wörterbuch und ersatzweise den Originaltext.
- T29-11. Ein fremdes Konto erhielt beim Projekt HTTP 403, über den kopierten, noch gültigen Dateilink jedoch HTTP 200. Der Controller prüft jetzt die angemeldete Person über Sitzung oder Sanctum, ihre Übereinstimmung mit der Signatur und ihre aktuelle Projektberechtigung. Flutter lädt die Datei nach Prüfung von Ursprung, Projekt und Anhang mit dem Sitzungstoken und ohne Weiterleitung herunter. Ein abgelaufener Link lässt sich durch Aktualisieren des Projekts erneuern. Ältere App-Versionen öffnen den Link extern und benötigen dort eine passende Browseranmeldung.

### Prüffälle

| Fall | Nachweis |
| --- | --- |
| T29-01 | Markenprofil im Web mit Unternehmensname, Land, Region, Ort, Register, USt-ID, Kontakt, E-Mail, Website und Bestätigungen angelegt. Neu geladen, API-Felder verglichen und Kontakt geändert. Native Formularprüfung separat mit Testtransport. |
| T29-02 | Ungültiges PNG im Formular mit Fehlermeldung. Ungültige URL per API mit 422. Zwei verschiedene PNGs hochgeladen, gespeichert und beide Werte nachgelesen. In der Werbung wurde das Hauptlogo als Motiv verwendet. Der Wechsel des Werbemotivs bei Änderung des Farbschemas wurde nicht geprüft. |
| T29-03 | Eigene Freigabe mit 403 verweigert. Prüfkonto lehnte über die API mit Hinweis ab. Der Sponsor las den Hinweis im Cockpit, änderte den Kontakt und reichte erneut ein. Nach Freigabe erschien die Marke im Verzeichnis. |
| T29-04 | Zwei Sponsoren desselben Vereins mit unterschiedlichen Vertragsdaten. Sponsor A las Verein, Zeitraum, Konditionen und 254 Euro. B sah nur seine eigene Vereinbarung. Die Detailabfrage für A lieferte B 404. |
| T29-05 und T47-01 | Vereinskonto öffnete die Marke, sendete eine Anfrage und las die Antwort im Verzeichnis. Sponsor A bestätigte sein Interesse mit Nachricht im Cockpit. Keine fremde Anfrage bei B, Antwortversuch mit 403 abgewiesen. |
| T29-06 und T47-02 | Vereinskonto legte über die API eine Leistung mit Verantwortlichem an und übermittelte ein JPEG. A verlangte im Web mit Text und Status „in Bearbeitung“ eine Korrektur. Verein ersetzte das Bild, A prüfte die neue Fassung und bestätigte „erfüllt“. Gleiche Leistung und Person im Vereinsabruf, B konnte sie nicht bearbeiten. Der Ablauf nutzt Status und Nachweistext. Eine eigene formelle Abnahme mit unveränderlicher Versionshistorie ist damit nicht belegt. |
| T29-07 | Profil angelegt und geprüft, Anzeigenformular mit Sponsor, Motiv, Ziel, 50 Euro, Zeitraum und Platzierung ausgefüllt. Der gespeicherte Entwurf hatte null Impressionen und wurde nicht ausgeliefert. |
| T29-08 und T47-03 | Selbstaktivierung des Entwurfs verweigert. Lokale Überweisungsbestellung durch Testadmin bestätigt, Prüfstatus kontrolliert, Freigabe über Admin-API. Anzeige mit Kennzeichnung im Sponsorbereich. Pause, Wiederaufnahme und Abschluss über die API, Ausspielung jeweils geprüft. Die exakten Zeitgrenzen prüfte PHP mit kontrollierter Uhr für dasselbe Banner vor Start, ab Start, zum Ende und danach. |
| T29-09 und T37-11 | Zusammenhängender Ablauf vom neuen Markenprofil bis zum Cockpit. Zwei bestätigte Sichtkontakte und ein Klick zum lokalen Ziel ergaben 50 Prozent CTR. API-Zähler und Cockpitanzeige verglichen. B hatte keine Kampagne im Arbeitsbereich und erhielt bei der Statusänderung 403. |
| T29-10 und T47-04 | Dieselbe gekennzeichnete Anzeige ohne und mit Messzustimmung geöffnet. Ohne Zustimmung und nach Widerruf war der Lead mit 403 gesperrt. Dazwischen ergaben zwei identische Meldungen einen Lead im Wert von 12 Euro. PHP verglich bei drei Impressionen anonym, zugeordnet und nach Widerruf wieder anonym, einschließlich der leeren IP-, Sitzungs- und Browserkennungen. |
| T29-11 | Persönlicher Agenturauftrag als Entwurf über die API erstellt. Über die Webseite eingereicht und mit Nachricht und PNG ergänzt. Die eigenen Dateibytes stimmten überein. Das andere Konto bekam 403 bei Projekt, Nachricht und kopiertem Link. Nach Statusänderung und Adminantwort über die API sah der Auftraggeber beide Nachrichten. Der Vereinsauftrag mit zwei Anhängen aus T45-06 bleibt eine eigene Reise. |
| T29-12 | FTP-Ziel und Nullbudget mit 422 abgewiesen. Nur der gültige Entwurf kam zur Auslieferung. Die tatsächliche Ausgabe blieb innerhalb von 50 Euro. Ausgeschöpfte Budgets und Tageslimits separat in PHP. |

### Testläufe und Grenzen

- Vier Reisen auf jeweils drei Breiten bestanden, insgesamt 12 von 12. Danach bestand der vollständige Kampagnenablauf erneut auf dem Desktop. Der Test wartet jetzt vor dem Screenshot auf das bestätigte Sichtbarkeitsereignis und ein geladenes Bild mit `naturalWidth > 0`. Die zunächst leere Motivfläche in den frühen Aufnahmen ließ sich als Zeitpunkt der Aufnahme erklären. Das fertige Motiv war im Desktop-Nachtest und im Smartphonebild sichtbar. Die erneute Prüfung mit `naturalWidth` erfolgte nur bei 1440 Pixeln. Das allgemeine Kopfzeilenlogo fehlte im isolierten Build. Bei den Kennzahlen wurden Zahlen und Beschriftung kontrolliert. Für die Balken im Zeitverlauf, die in der Desktopaufnahme leer erschienen, steht eine gesonderte visuelle Prüfung aus.
- Browserauswahl mit `node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/sponsors.config.cjs tests/Browser/sponsors-live.spec.mjs`, getrennt über `--grep` für T29-01, T29-04, T29-07 und T29-11. Eigene Fixture `tests/Fixtures/browser_qa_sponsor.php` über `seed-sponsor`. Die Konfiguration in `tmp` ist lokal. Die Spec nutzt regulär den Browser-QA-Runner. Die Oberflächen wurden mit den verbundenen HTTP-Endpunkten geprüft. Die Adminentscheidungen, die Vereinsseite der Leistung und die Erstfassung des Agenturauftrags kamen über authentifizierte API-Aufrufe aus den Browsersitzungen.
- PHP 8.4.27 mit PHPUnit 11.5.56, `APP_ENV=testing`, SQLite `:memory:`, Array-Mailer, Array-Cache. `php -d memory_limit=768M vendor/phpunit/phpunit/phpunit --bootstrap vendor/autoload.php --do-not-cache-result` mit `tests/Feature/AdConversionConsentTest.php`, `tests/Feature/AdDeliveryPlacementTest.php`, `tests/Feature/AgencyAdsOptimizationContractTest.php`, `tests/Feature/ClubSponsorPartnershipReviewTest.php`, `tests/Feature/ClubSponsorPermissionsTest.php`, `tests/Feature/MobileEditorialSponsorApiTest.php`, `tests/Feature/SponsorAgencyWorkspaceContractTest.php`, `tests/Feature/SponsorContractFileTest.php`, `tests/Feature/SponsorDeliverableManagementTest.php`, `tests/Feature/SponsorInquiryFlowTest.php`, `tests/Feature/SponsorModuleGapMatrixContractTest.php`, `tests/Feature/SponsorOrganizationWorkspaceTest.php`, `tests/Feature/SponsorProfileParityTest.php`, `tests/Feature/WebsiteProjectCollaborationTest.php`, `tests/Feature/WebsiteProjectFileRetentionTest.php`, `tests/Feature/WebsiteProjectTest.php`, `tests/Unit/SponsorCampaignMobileReadinessContractTest.php`, `tests/Unit/SponsorCampaignWebReadinessContractTest.php`, `tests/Unit/SponsorProfileReviewTest.php`. 109 Tests und 1.518 Assertions bestanden. Danach `AdDeliveryPlacementTest.php` mit erweitertem Sponsor-Zeittest erneut ausgeführt, 11 Tests und 488 Assertions bestanden. Die Läufe überschneiden sich. PHP meldete beim Start zwei veraltete Sitzungseinstellungen.
- `node --test tests/Frontend/sponsorEvidence.test.mjs` bestand mit einem Test. `node --check tests/Browser/sponsors-live.spec.mjs` und `php -n -l tests/Fixtures/browser_qa_sponsor.php` bestanden.
- Zentrale Flutter-Läufe im Ordner `mobile/airmius_mobile` mit Testtransport. Ausgangslauf mit den vier `sponsor_*`-Tests sowie `commerce_campaign_metrics`, `airmius_ad_slot` und `admin_campaign_inline_status` bestand mit 53 Tests. Nach Änderungen bestanden 25 Tests aus `test/sponsor_profile_test.dart` und sieben aus `test/website_project_upload_test.dart` und `test/website_project_test.dart`. Die gezielte Analyse war sauber. Der Downloadtest prüfte korrekte Bytes, fremden Host, abweichendes Schema, falsche Projekt- und Anhangs-ID und Weiterleitung mit einem HTTP-Testclient.
- Keine native Liveverbindung oder Geräteprüfung, keine Betriebssystemdialoge für Dateiauswahl und Speichern, keine echte Abrechnung, kein Mailtransport, keine visuelle Prüfung sämtlicher Sprachen oder Anzeigeformate. Das isolierte Build bildet die statischen Dateien der Gesamtseite nur teilweise ab. Die Wirkung von Berechtigungsänderungen und der Linkablauf sind in PHP belegt. Eine systemweite Datenschutzfreigabe folgt daraus nicht.

## 15.12.2026 · Runde 49

Web und Flutter wählen unter 101 gleichnamigen Vereinen nach Nummer aus. [Sponsorenverwaltung und Verträge](admin-sponsors-r49.md) dokumentiert die URL-, Datei- und Rechteprüfungen. [Gemeinsamer Testbericht](runde-49.md).
