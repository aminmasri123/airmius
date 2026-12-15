# Partnerschaftsantwort und Kampagnenprüfung

Runde 27 vom 15.12.2026. Grundlage sind der aktuelle lokale Arbeitsbaum sowie die früheren Einträge zu UI-04 in `docs/KNOWN_BUGS.md` und `docs/TEST_RESULTS.md`. Die frühere fehlerhafte Weiterleitung zur Teamübersicht ließ sich im aktuellen Web nicht mehr reproduzieren. Der Eintrag in `tests/Browser/sponsor-handbook.spec.mjs` deckt die Ablehnung über die Liste ohne Antworttext ab. Der neue Test ergänzt den direkten Weg über die Benachrichtigung.

## T29-04 und T29-05

Ein Sponsor öffnet im Cockpit „Partnerschaft anfragen“, wählt die Vereine A und B und sendet je ein Paket mit Nachricht. Das berechtigte Vereinskonto öffnet jede Anfrage aus der Benachrichtigung, prüft den Absender und Text und bestätigt für A die Ablehnung und für B die Annahme mit jeweils eigener Antwort. Nach Neuladen stehen Antwort und Status weiter auf der Vereinsseite, die Entscheidungsaktion ist entfernt. Ein erneuter Versuch per API liefert 409. Ein anderer Vereinsinhaber erhält für Detail und Entscheidung 403. Eine Anfrage unter der falschen Vereins-ID desselben Verwalters liefert 404.

Der Sponsor öffnet die beiden Rückmeldungen über das Nachrichtenmenü. Die Verweise führen nun zur passenden Organisation und zur aufgeklappten Partnerschaft. Der Test ergänzt weitere Anfragen, bis die frühere Ablehnung hinter den ersten fünf Einträgen steht. Die App und das Web priorisieren den verlinkten Datensatz aus den für diese Organisation gelieferten Einträgen. Der Abruf einer einzelnen Partnerschaft enthält für berechtigte Sponsoren ebenfalls die Antwort.

Im verbundenen Desktoplauf öffnete die Vereinsverwaltung in zwei Flutter-Sitzungen die neue Benachrichtigung, prüfte Paket und Nachricht und bestätigte jeweils eine Annahme und Ablehnung mit eigenem Antworttext. Beide Texte erreichten das passende Sponsor-Konto im Web. Die App begrenzt das Feld jetzt wie Web und API auf 2.000 Zeichen. Eine dritte Flutter-Sitzung öffnete als Sponsor die frühere Ablehnung aus den Benachrichtigungen. Sie stand inzwischen an Position sieben und wurde im Web und in Flutter anhand der Partnerschafts-ID mit Antworttext geöffnet.

Im ersten verbundenen Lauf überschritt das Statusfeld einer ausstehenden Anfrage bei 390 Pixeln die Flutter-Karte um 89 Pixel. Vereinsname und Status stehen jetzt untereinander. Im Wiederholungslauf blieben alle drei Sitzungen ohne Layoutfehler. Auf der Webansicht bei 390 Pixeln teilten sich Seitentitel und Anfrageaktion zu wenig Platz. Die Überschrift erhält dort nun eine eigene Zeile.

### Datenschutz und parallele Entscheidungen

Der neue PHP-Test zeigte bei beiden Entscheidungen zunächst vier statt zwei Empfänger. Auch eine noch offene und eine bereits abgelehnte Einladung erhielten den Antworttext. Jetzt erhalten nur das Eigentümerkonto und aktive Mitglieder die Benachrichtigung. Ein Eigentümer mit zusätzlicher Mitgliedschaft erhält sie einmal. Der Einzelabruf für beide nicht aktiven Konten liefert 404. Alte Benachrichtigungen wurden nicht geändert. Ob entsprechende frühere Zustellungen außerhalb der Testumgebung existieren, ist ungeprüft.

Die Entscheidung und das Zurückziehen ändern jeweils nur noch eine ausstehende Anfrage. Zwei vor der Entscheidung geladene Modellexemplare simulierten überholte Bearbeitungsstände. Eine zweite, entgegengesetzte Antwort lieferte 409, ein verspäteter Rückzug 422. Die erste Antwort blieb unverändert. Damit wurde keine zeitgleiche Schreiblast auf einem Produktionsdatenbanksystem simuliert.

## T33-16

Ein neuer Sponsor erstellt sein Profil im Browser. Vor Freigabe fehlt das Profil für den Gast. Die Verwaltung öffnet nach Anmeldung und zweitem Faktor die Profilprüfung. Eine unbegründete Ablehnung wird im Formular gestoppt. Nach der Freigabe sieht das Sponsor-Konto den bestätigten Status über die lokale API und der Gast das Profil im Verzeichnis.

Ein synthetischer Kampagnenentwurf mit 50 Euro Budget und lokalem Bild erscheint vor Freigabe nicht in der Werbefläche. Die verfrühte Aktivierung liefert 422. Eine lokale Testbestellung per Überweisung und deren manuelle Testbestätigung über die API setzen den Status auf `pending_review`. Die Verwaltung gibt die Kampagne in der Webansicht „Ads“ frei und pausiert sie danach. Das Sponsor-Cockpit zeigt beide Status. Ein eigenes Gastfenster zeigt die aktive Anzeige mit geladenem Motiv (`naturalWidth > 0`). Nach der Pause liefern weder die Platzierungsabfrage noch die Gastseite diese Kampagne. Die abgerufenen Kosten überschreiten das Budget nicht. Der Test schöpft es nicht aus.

## Umgebung und Nachweise

Windows, eigene lokale SQLite unter `tmp/qa15-learning` auf `127.0.0.1:44916`. Zufällig erzeugte Testkonten aus `seed-sponsor` und `seed-workspace`, Array-Mailer und blockierte externe Browserziele. Keine reale Bestellung, Geldbewegung, Mail- oder Pushzustellung.

- PHP 8.4.27 mit `TEST_TOKEN=recruiting-r27`, `APP_ENV=testing`, SQLite `:memory:` und `vendor/phpunit/phpunit/phpunit --bootstrap vendor/autoload.php --do-not-cache-result`. Bestanden mit 37 Tests und 767 Assertions in `SponsorPartnershipResponseTest`, `ClubSponsorPartnershipReviewTest`, `SponsorProfileParityTest`, `SponsorOrganizationWorkspaceTest`, `SponsorInquiryFlowTest` und `AdDeliveryPlacementTest`.
- Edge mit `node node_modules/@playwright/test/cli.js test -c tmp/qa15-learning/sponsors.config.cjs tests/Browser/sponsor-reply-live.spec.mjs` nach isoliertem Vite-Build. Die projektspezifischen Läufe sind unten einzeln aufgeführt.
- Desktop 1440 × 900 bestand für T33-16 und für die Partnerschaftsantwort in getrennten Läufen. Die drei Flutter-Sitzungen liefen mit `AIRMIUS_QA_FLUTTER_BRIDGE=1` und `test_qa/sponsor_reply_bridge_test.dart`, jeweils 390 × 844 mit dem echten lokalen API-Client. Tablet 768 × 1024 und Smartphone 390 × 844 bestanden für beide Browserfälle, einschließlich des älteren Eintrags auf Position sechs. Ein zusätzlicher Smartphone-Lauf mit `tmp/qa15-learning/mobile-heading.spec.mjs` prüfte nach dem Layoutwechsel die einzeilige Überschrift und das Öffnen des Anfrageformulars. Die Screenshots liegen im isolierten Spiegel unter `sponsorb`, `sponsorC`, `sponsorE`, `sponsorF` und `sponsorG`.
- Die sieben Flutter-Dateien `test/sponsor_profile_review_navigation_test.dart`, `test/sponsor_profile_test.dart`, `test/sponsor_contract_client_test.dart`, `test/sponsor_inquiry_draft_test.dart`, `test/admin_campaign_inline_status_test.dart`, `test/airmius_ad_slot_test.dart` und `test/commerce_campaign_metrics_test.dart` bestanden mit 54 Tests bei `--no-pub --concurrency=1` jeweils vor und nach der letzten Layoutkorrektur. Die gezielte Analyse aller vier geänderten Dart-Dateien nach dieser Korrektur meldete keine Probleme.

## Grenzen

Der Sponsor-Arbeitsbereich lädt aktuell die 50 jüngsten Datensätze. Ältere als diese 50 sind vom neuen Öffnen über die ID nicht abgedeckt. Bereits gespeicherte Benachrichtigungen mit dem alten Link wurden nicht umgeschrieben. Die Flutter-Prüfung verwendete deutsche Widgets und eine lokale API. Keine Geräteinstallation, kein nativer Push. Der komplette T33-16-Verwaltungsweg wurde im Web bedient. Die App-Prüfungen zur Kampagne liefen mit Testtransport. In der schmalen Admin-Tabelle liegen Kampagnenname und Aktionen teilweise in unterschiedlichen horizontalen Ausschnitten.
