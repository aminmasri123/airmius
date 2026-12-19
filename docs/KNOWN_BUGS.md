# Airmius – Bekannte Fehler und Verdachtsfälle

## 17.12.2026 · Familienkalender in Datenauskunft und Anonymisierung

**Bestätigte Datenschutzlücke, lokal behoben:** Der JSON-Export enthielt persönliche Familienkalendereinträge nicht. Die Inaktivitätsanonymisierung entfernte sie ebenfalls nicht, sodass private Titel, Orte oder freigegebene Termine erhalten bleiben konnten. Der Export enthält jetzt ausschließlich Einträge, die das Konto angelegt hat oder die für das Konto als Kind angelegt wurden. Die Anonymisierung löscht genau diese Einträge. Regressionstests prüfen zusätzlich, dass geteilte Termine anderer Teammitglieder nicht in die Datenauskunft gelangen und fremde Kalendereinträge bei der Anonymisierung erhalten bleiben.

## 17.12.2026 · Datumsformat im Trainer-Cockpit

**Bestätigter Darstellungsfehler, lokal korrigiert:** Das Web-Cockpit verwendete lokalisierte ausgeschriebene Monatsnamen, während Flutter einzelne Perioden-, Sitzungs- und Verlaufstermine ungefiltert als ISO-Datum anzeigte. Beide Oberflächen formatieren angezeigte Daten jetzt numerisch als `dd.MM.yyyy`; Uhrzeiten bleiben bei Zeitstempeln erhalten. Ausnahme: Das native Web-`input[type=date]` wird vom Browser und Betriebssystem formatiert und kann daher abhängig von deren Spracheinstellungen abweichen.

## 17.12.2026 · Fehlender Traineranträge-Eintrag in der Web-Sidebar

**Bestätigter Fehler, lokal korrigiert:** Die Verwaltungsroute `/admin/trainer-applications` und die App-Navigation waren vorhanden, der Eintrag fehlte jedoch in der Web-Sidebar. Die Desktop-Navigation zeigt ihn jetzt für Konten mit `system.manage` neben Vereinsprüfung und Sponsor-Anträgen.

## 17.12.2026 · Öffentliche Challenge durch Ersteller löschbar

**Bestätigter Fehler, lokal korrigiert:** Der Ersteller einer öffentlichen Challenge erhielt trotz vorhandener Autorenschaft keine Löschfreigabe, weil `canEdit` für öffentliche Challenges nur Moderatoren berücksichtigte. Jetzt zählt der Ersteller zusätzlich als berechtigter Editor/Owner. Nach dem Abbrechen bleibt Bearbeitung gesperrt, das Löschen ist für den Ersteller weiterhin möglich.

## 17.12.2026 · Recruiting-Statusbenachrichtigungen

**Bestätigter Fehler, behoben und per CI/Hostinger verifiziert:** Vorher wurden verknüpfte Bewerberkonten nur bei den Statuswechseln „Angebot“ und „Eingestellt“ benachrichtigt, nicht bei Prüfung, Kontakt, Vorstellungsgespräch oder Ablehnung. Jetzt erzeugt jeder tatsächliche Statuswechsel eine lokalisierte Web-/App-Benachrichtigung mit Link zur Stellenanzeige. Die Regressionstests und Veröffentlichung bestanden in Main-Lauf [50039984277](https://github.com/aminmasri123/airmius/actions/runs/50039984277); die öffentliche Deployment-Kennung bestätigt Commit `7ddb1a262d02c1f6764daf4c0757e59278494f4c`. Bewerbungen ohne verknüpftes Benutzerkonto können keine kontobasierte Web-/App-Benachrichtigung empfangen; E-Mail-Versand ist nicht Teil dieser Änderung.

## 17.12.2026 · Hostinger-Veröffentlichung und Test-Baselines

- **Vorübergehender Betriebsfehler, Ursache ungeklärt:** In [Hostinger-Lauf 50033318350](https://github.com/aminmasri123/airmius/actions/runs/50033318350) bestanden Tests und Build, aber die SSH-Verbindung im Veröffentlichungsschritt lief in einen Timeout. Der spätere Main-Lauf [50039984277](https://github.com/aminmasri123/airmius/actions/runs/50039984277) veröffentlichte erfolgreich; die öffentliche Deployment-Kennung bestätigt den ausgelieferten Commit. Keine SSH-Zugangsdaten in Protokolle oder Tickets übernehmen.
- **Bestätigte CI-Testabweichung, Produktfehler nicht nachgewiesen:** [Lauf 50035518214](https://github.com/aminmasri123/airmius/actions/runs/50035518214) meldete eine Abweichung im `live_workout_phone.png`-Golden. Lokale Frontendtests melden außerdem 99 erwartete statt 100 vorhandene UI-Inventareinträge. Ursache und Zuständigkeit sind getrennt zu prüfen; weder Golden noch Inventar wurde ungeprüft aktualisiert.

## 15.12.2026 · Runde 49 · Kontozuordnung, Zahlungen und Verwaltung

Lokal reproduziert und behoben wurden eine falsche Zuordnung bei gleicher Kontaktadresse, unnötige Angaben in Exporten und Zahlungsdiagnosen, eine unpassende Zahlungsbestätigung sowie fehlerhafte Listenwechsel. Historische Protokolle und früher erteilte Rechte bleiben unberührt. Einige native Tarifaktionen sind weiterhin offen. [Belege](qa/runde-49.md).

## 15.12.2026 · Trainerfreigabe und Arbeitsbereichwechsel

T15-01 war bis Runde 48 in der Prüfmatrix als Widerspruch vermerkt. Nach der Entscheidung vom 15.12.2026 vergibt `AccountRoleApplicationService::submitTrainer` keine vorläufige Rolle mehr. Die Ablehnungsmitteilung behauptet keinen Rechteentzug. Das Finanzkonto im ersten Browserlauf hatte laut `ClubPermissions` ein eigenes Leserecht. Die erneute Prüfung mit einem unabhängigen Sportlerkonto bestand. [Nachweise](qa/freigabe-und-wechsel.md). Offener Unterschied bei T35-01: Flutter verlangt Sportart, Schwerpunkt und Erfahrung, das Web verlangt Erfahrung, die API akzeptiert auch einen Antrag ohne diese Angaben. Quellen sind `registration_onboarding_screen.dart`, `RoleApplications/Trainer.vue` und `AccountRoleApplicationController::store`. Die fachliche Pflichtfeldregel bleibt zu klären.

## 15.12.2026 · Runde 48 · Chat und Verwaltung

[Runde 48](qa/runde-48.md) behebt zu umfangreiche Chatantworten, zusätzliche Abfragen pro Reaktion, falsche Zielrechte bei der Kontobearbeitung, leere letzte Rollenseiten und fehlenden Schutz von Sportbezügen. Die [Grenzen der Verwaltungsprüfung](qa/admin-lists-r45.md) und die beiden getrennten Trainerstände sind dokumentiert.

## 15.12.2026 · Runde 47 · Behobene Fehler und verbleibende Grenzen

Bestätigt und lokal behoben waren die Umwandlung einer nicht gesetzten Freigrenze in kostenlosen Versand, eine unbeabsichtigte Ländervorgabe beim Bearbeiten, ein Typfehler der Flutter-Suche, eine leere letzte Antragsseite und die Speicherung von Moderationsgründen für spätere Übertragung. Die [Nachweise](qa/runde-47.md) umfassen auch den Erhalt der Vereinsdetailseiten und das Abweisen veralteter Kontaktänderungen. Bereits gespeicherte Versandregeln lassen sich ohne Kenntnis der beabsichtigten Einstellung nicht sicher automatisch ändern. Der Schutz vor konkurrierenden Kontaktänderungen ist bei alten Apps ohne Versionskennung begrenzt. Keine produktiven Daten geändert.

## 15.12.2026 · Runde 46 · Korrigierte Zuordnungen und Anzeigen

[Lokale Nachweise](qa/runde-46.md) für getrennte Währungen im OSS-Bericht, Tageszeit der Anzeigen und getrennte Verkäuferprofile. Mehrdeutige Altprofile werden im persönlichen Kontext nicht verwendet. Ob solche Datensätze im tatsächlichen Bestand existieren, wurde nicht geprüft. Kotlin- und SDK-Warnungen beim Android-Debug-Build bleiben offen.

## 15.12.2026 · Runde 45 · Erneuter Zugriff nach Wechsel

[Behoben und nachgeprüft](qa/runde-45.md) sind die unerreichbaren späten Chatkontakte, die Wiederholung einer erneut ungelesenen Meldung, veraltete Sitzungshinweise, sensible App-Diagnosen, das bisherige Limit der Verwarnungen und Unterschiede bei Redaktionskategorien. Eine Rechteänderung ohne Verbindung oder lokales Wechselsignal kann erst beim nächsten Abgleich erkannt werden. Die [Abnahmelücken](qa/admin-lists-r45.md) bleiben dokumentiert.

## 15.12.2026 · Runde 44 · Verbleibende Grenzen

Die [Nachprüfung](qa/runde-44.md) deckt den Checkout, Belegkamera, Chat, Dateifreigabe und Zahlungszuordnung ab. Nach Wiedererteilung der Freigaberechte kann ein noch gültiger Link erneut nutzbar werden. Zum dauerhaften Beenden ausdrücklich widerrufen. Vollständiger Gerätevergleich und Anbieteranmeldung bleiben offen.

## 15.12.2026 · Runde 43 · Nachgewiesene Fehler und verbleibende Grenzen

- Behoben und lokal nachgeprüft wurden fälschlich erfolgreiche Mailaktionen, fehlende erneute Rechnungszuordnung, unvollständige Berichtslisten, zu umfangreiche Auditantworten, nicht erreichbare Profilaktionen und der Dialogüberlauf im Querformat.
- Die bisherige Anzeige alter Push-Mitteilungen nach Kontowechsel konnte im Android-Emulator reproduziert werden. [Der Abgleich](qa/push-switch-r43.md) entfernt sie nach erfolgreichem Serverkontakt. Bereits unterwegs befindliche Systemmeldungen können bis zum Abgleich sichtbar bleiben.
- Die bisher fehlende persönliche Schlüsselausgabe ist jetzt für konkrete Vereinsrechte vorhanden. Die automatische Rolle `club_owner` ist gewollt. Eine nach Transportannahme fehlgeschlagene Belegbuchung bleibt zur manuellen Prüfung reserviert. [Weitere Grenzen](qa/runde-43.md).

## 15.12.2026 · Runde 42 · Reproduzierte und lokal korrigierte Fehler

Die [Produktvorlage](qa/product-import-r42.md) lieferte 404. Eine verspätete Aktualisierung der Benachrichtigungen konnte die vorherige Seitenzahl wiederherstellen. Korrektur auf vier Breiten bestätigt. Die [Anmeldung](qa/social-login-r42.md) zeigte bei Abbruch eine Fehlerseite. [Geplante Nachrichten](qa/chat-scheduled-r42.md) blieben nach Rechteentzug versendbar. [Private Profilangaben](qa/profile-recommendations-r42.md) und die Zuordnung von Trainerbestätigungen wurden korrigiert. Bereits vorhandene Bestätigungen wurden nicht rückwirkend geprüft. Für ältere App-Versionen bleiben die dokumentierten Einschränkungen beim Abbrechen und Anmelden.

## 15.12.2026 · Runde 41 · Befunde aus der Parallelprüfung

Lokal behoben sind die fehlende Gastvorschau, die bei 100 Vereinen abgeschnittene Supportauswahl, der Dialogüberlauf, widersprüchliche Zuweisungen und Antworten im Schutzpostfach, überholte GPS-Ergebnisse sowie fehlerhafte Zuordnungen und Rollenänderungen im Sponsorenteam. [Alle 16 teilbelegten Fälle](qa/parallel-16-r41.md) enthalten weiter offene Nachweise. Eine abweichende Rollenvorgabe ist als Entscheidung dokumentiert. Es gab keinen Test mit Produktionszugängen.

## 15.12.2026 · Runde 40 · Grenzen der Nachprüfung

Die veraltete Rechnung im Verlauf nach dem Kontowechsel, die erneute Anzeige von Android-Systemmeldungen des vorherigen Kontos und der schmale Supportfilter wurden lokal korrigiert. Der Browser kann einen Kontowechsel in einem anderen Tab ohne Meldung zwischen Tabs und ohne Netzwerk erst beim nächsten verfügbaren Signal erkennen. Die App kann bereits beim Provider liegende Benachrichtigungen nicht zurückrufen. Android-Einträge ohne passende Kennung bleiben unberührt. Die App-Auswahl im Support umfasst weiterhin höchstens 100 Vereine. Die Ticketseiten selbst sind davon unabhängig.

## 15.12.2026 · Runde 39 · Korrigierte Fehler und Grenzen

Lokal korrigiert sind die Rollenliste mit HTTP 500, falsche oder veraltete Antragstreffer, zurückkehrende Vereinsrechnungen im Browserverlauf, überzählige Bankdaten im Auszahlungsindex und nicht abgefangene Fehler der Medienauswahl. [Reproduktion und Nachweise](TEST_RESULTS.md).

Ohne WebCrypto oder verfügbaren Sitzungsspeicher kann der Browser technisch unverschlüsselte Verlaufseinträge behalten. Geprüft wurde die unterbundene Anzeige im getesteten Ablauf. Andere Browser, physische Geräte und externe Anmeldung stehen aus. Die Rechtepolitik für Trainer und erste Vereinsinhaber ist unverändert.

## 15.12.2026 · Runde 38 · Bestätigte und lokal behobene Fehler

* T34-05 · Eine ältere Websuche konnte nach Anmeldung eines anderen Kontos eine Ansicht im neuen Konto speichern. Auch die Beitrittsanfrage konnte das neue Konto treffen. Der aktuelle Webclient meldet bei abweichender Konto-ID HTTP 409. [Nachweis und Grenzen](qa/search-web-r38.md). In Flutter wurden alte Treffer, Dialoge und eine zu späte Antwort sowie ein unbehandelter Sofortfehler nachgestellt. [App-Gegenproben](qa/search-app-r38.md).
* T33-13 und T36-11 · Der [Rechnungseingang](qa/invoice-window-r38.md) lud vor der Seitenteilung den Gesamtbestand. Zwei Arten von Outfit-Nummern verursachten Doppelzählungen, verschiedene Währungen erschienen in einer Euro-Summe. Die Gegenproben prüfen normale und fremdsprachige Altbelege, Referenzen, Erstattungen und gemischte Währungen.
* T33-21 und T34-10 · Drei Filter fehlten. Geplante Zustellungen konnten als erledigt markiert werden. Vollständige Kontexte und technische Fehler gelangten in die Antworten. [Mailcenter](qa/admin-mail-r38.md) beschränkt Aktionen und Diagnosefelder. Der erste vollständige PHP-Lauf zeigte vier fehlende Verweise auf die neuen Übersetzungsdateien. Verweise ergänzt und deutsche Ausgabe direkt geprüft.

## 15.12.2026 · Runde 37 · Lokal behoben und nachgeprüft

[Ernährung](qa/nutrition-server-r37.md) konnte Einträge am Tagesrand der falschen Woche zuordnen und nach 80 Einträgen unvollständig summieren. Beim ersten Öffnen änderte sich das Trinkziel auf dem Dashboard. Eingaben gingen beim Verlassen oder bei einem Speicherfehler verloren. Die [App-Vorschau der Auskunft](qa/nutrition-app-r37.md) konnte nach der Abmeldung sichtbar bleiben. Die [Redaktion](qa/admin-editorial-r37.md) ignorierte „0“ und lieferte nach einem Statuswechsel am Listenende eine leere Seite. Regressionstests bestanden. In der Webadresse kann nach dem Wechsel noch die alte Seitennummer stehen.

## 15.12.2026 · Runde 36 · Reproduziert und lokal korrigiert

[Posteingang](qa/notifications-web-r36.md) zählte wiederholte Hinweise doppelt und zeigte veraltete Daten nach einem Wechsel. In [Flutter](qa/notifications-app-r36.md) bestätigte das Öffnen mitunter zweimal und behielt den alten Status. [Versand](qa/notifications-server-r36.md) konnte bei später Registrierung oder gleichzeitigem Abruf das falsche Gerät berücksichtigen oder eine Meldung mehrfach zustellen. Die [Abofilter](qa/admin-parity-r36.md) fehlten in App und API, leere Treffer führten zu falschen Aussagen über den Gesamtbestand.

Offen bleiben insbesondere physische Geräte und externe Zustellung. Bei Altregistrierungen fehlt bis zur nächsten authentifizierten Anmeldung der Geräteadresse die konkrete Sitzungsbindung. Im lokalen Spiegel lieferte eine Registrierung ohne die neue Spalte HTTP 500. Der Nachlauf mit Migration war erfolgreich.

## 15.12.2026 · Runde 35 · Entwurfsstand und private Titel

Lokal behoben und nachgeprüft sind die abgewiesenen privaten Anhänge, die fremde Auftragsanzeige im Sponsoring, ein veralteter Webverlauf beim Seitenwechsel und in Flutter das Verwerfen einer unbestätigten Auswahl ohne Serverabgleich. Ein alter Client kann nur Entwürfe ohne Anhänge direkt einreichen. Bei vorhandenen Dateien muss eine Version mit Vorschau und Versionsabgleich genutzt werden. [Prüfung](qa/website-draft-access-r35.md).

## 15.12.2026 · Runde 34 · Nachprüfung von Zugriff und Darstellung

Lokal behoben sind fremde Bestellpositionen in der Detailantwort, gekürzte Auswahl- und Rechnungstreffer, verspätete Verwaltungsdaten nach Kontowechsel, abgeschnittene Namen, Überläufe im Teamdialog und veraltete Berechtigungsanzeigen. Die Nachweise stehen in der [Abnahmeliste](qa/AIRMIUS_WEB_ABNAHME.md). Ältere Clients können weiterhin gekürzte Zusammenfassungen abrufen. Android „Ask every time“ führte nach zweimaliger Ablehnung wieder zu den Einstellungen. Der erneute Scanneraufruf in genau diesem Zustand ist offen.

## 15.12.2026 · Runde 33 · Behobene und verbleibende Grenzen

Korrigiert sind die falsche Rechnungszuordnung bei der manuellen Zahlung, der leere Sponsoreditor, abgeschnittene Auswahlfelder ab den bisherigen Listenlimits und verspätete Teamergebnisse für den vorherigen Verein. Bestehende Buchungen wurden nicht geändert. Ältere Clients ohne Seitenparameter nutzen weiterhin begrenzte Startlisten. Die getesteten Verlassensdialoge decken Browser-Zurück innerhalb derselben Inertia-Seite noch nicht vollständig ab.

## 15.12.2026 · Runde 32 · Grenzen von Listen und alten Laufdaten

[Verwaltung](qa/admin-list-parity.md) · Bei der Sponsorenverwaltung bleiben feste Grenzen von 500 Sponsoren, 100 Anfragen und 100 Vereinen. Größere Bestände und einzelne Auswahlfelder sind weiter zu prüfen. Aus dem Seitenwechsel der Teamübersicht folgt keine Aussage über separate Teamauswahlen anderer Module.

[Hintergrundaufgaben](qa/scheduler-coverage-followup.md) · Neue Lieferläufe respektieren das Kündigungsende. Bereits verschobene Alttermine wurden nicht automatisch verändert. Die Bereinigung hält die Obergrenze von standardmäßig 5.000 Einträgen je Lauf ein. Bei mehr fälligen Einträgen kann ein Rückstand entstehen.

## 15.12.2026 · Runde 31 · Bestätigte Befunde

In der Chatansicht verdeckte die Tastatur im Querformat die Eingabe. In der Chatliste fehlte der Gesamtzähler im Kopf und gesendete Nachrichten trugen schon vor Zustellung ein doppeltes Häkchen. Die Korrekturen wurden im virtuellen Android-Gerät und mit Widget-Tests belegt. Die Outfitverwaltung verlor Einträge ab Abo 101 beziehungsweise Lieferung 151 aus der Anzeige. Die App errechnete Zahlen aus dem Ausschnitt. Die korrigierten Seiten und Summen wurden lokal verglichen.

Bei Inaktivitätswarnungen fehlte im Callback der Zugriff auf den Maildienst. Das Warnungsdatum wurde auch bei Ablehnung der Übergabe gesetzt. Das ist für zukünftige Läufe korrigiert. Aus früher gespeicherten Zeitpunkten lässt sich der tatsächliche Versand allein nicht ableiten. Es wurde kein Bestandskonto verändert.

## 15.12.2026 · Runde 30 · Belegte Korrekturen und offene Nachweise

Behoben und lokal nachgeprüft wurden der fehlende Einstieg für bestehende Vereinsmitglieder, zu schmale Namensfelder, der abgeschnittene Outlook-Text, interne Rechnungs- und Mitgliedsstatus, die unlesbare Auswahl im hellen Design und das überschriebene Systemdesign der Gastseite. Die beschriebenen Prüfungen decken konkrete Nutzerwege ab. Die fehlenden Methodenaufrufe und rein negativen Fälle aus der [Messung](qa/route-coverage-followup.md) sind Prüflücken, ein Fehler in der jeweiligen Funktion ist dadurch noch nicht belegt.

## 15.12.2026 · Runde 29 · Prüfumfang und Grenzen

Lokal behoben sind der falsche Titel beim direkten Kurseinstieg, der verlorene Aufgabenbezug, die erzwungene Einladungsansicht im Kader, der weiter aktive Serverstatus nach einer Offline-Pause und der Überlauf der App-Fußleiste bei großer Schrift. Die Android-Prüfung nutzt synthetische Positionen. Reale Geräte mit Energiesparmodus, iOS und echte externe Zustellung bleiben zu prüfen. Siehe [Prüfmatrix](qa/airmius-web-pruefmatrix.csv).

## 15.12.2026 · Runde 28

Die Grenze der ersten 50 Partnerschaften ist beim Einzelabruf behoben. Die Bildschirmleser-Fälle T35-07 und T46-02 sind über die angezeigte TalkBack-Ausgabe geprüft. Offen bleiben die externe Anmeldung und der Abgleich der tatsächlichen Gerätefunktionen aus der [Prüfmatrix](qa/airmius-web-pruefmatrix.csv).

Drei Vorgaben unterscheiden sich vom aktuellen Produkt. Die allgemeine Trainerrolle gilt bereits während der Prüfung (T15-01). Die erste Vereinsgründung aktiviert `club_owner` (T17-01). Das Websiteprojekt erlaubt Nachrichtenanhänge erst nach Einreichung (T45-06). Bis zur fachlichen Entscheidung bleiben diese Regeln erhalten und die Fälle teilbelegt.

## 15.12.2026 · Runde 27

Die vorläufige Trainerrolle während eines laufenden Antrags widerspricht dem Erwartungstext in T15-01. Eine abweichende Produktentscheidung wurde in dieser Runde nicht getroffen. Der gezielte Verweis auf eine Partnerschaft erfasst nur die 50 jüngsten geladenen Verträge. Die alte Benachrichtigungshistorie wurde nicht geändert. Die offenen Geräte- und Identitätsprüfungen stehen in der [Prüfmatrix](qa/airmius-web-pruefmatrix.csv).

## 15.12.2026 · Runde 26 · Bestätigte Korrekturen und Grenzen

Eine offene Verbindung konnte nach einem Austritt neue Chatdaten erhalten. Im lokalen Reverb-Nachtest gelangen keine weiteren Chatdaten an die ausgeschiedene Person. Auf einem alten Kalenderkanal bleiben inhaltslose Aktualisierungssignale erkennbar. Der neue Zustand setzt die gemeinsame Bereitstellung von Web und Server voraus.

Eine ältere App-Ansicht konnte die spätere Privatstellung einer Sportart beim Ändern der Erfahrung zurücksetzen. Der Fix erfordert die aktuelle App und API. Bereits installierte frühere Versionen kennen das neue Feld für eine gezielte Sichtbarkeitsänderung nicht.

## 15.12.2026 · Runde 25 · Lokal behoben und erneut geprüft

Die Finanzrolle sah fremde Anträge im Verein. In der App konnte ein offener Widerrufsdialog nach einem Kontowechsel auf das falsche Konto wirken. Ein erfolgreicher Einspruch ließ den Beitrag teils verborgen. Fehler von Sportdiensten konnten die nächste Synchronisierung verfälschen. Diese Fälle wurden behoben und lokal nachgestellt. Details und verbleibende Grenzen stehen im [Prüfprotokoll](TEST_RESULTS.md).

Die bisherige SQLite-Kopie konnte bestätigte Änderungen verlieren. Schreiben und Bereinigung meldeten auf abgelehnte Speicheroperationen teilweise Erfolg. Der native MariaDB-Treiber fehlte. Die lokalen Wiederholungen sind erfolgreich. Eine auf dem Produktionsserver vorhandene Sicherung ist damit nicht überprüft.

## 15.12.2026 · Runde 24 · Lokale Korrekturen und verbleibende Grenzen

Der unberechtigte Zugriff auf ältere Einzelpläne und die doppelte Übernahme einer neu erzeugten KI-Vorschau wurden mit vorher fehlschlagenden Tests reproduziert und korrigiert. Ältere Übernahmen ohne Zuordnung zur Erzeugung werden nicht rückwirkend zusammengeführt. Bei einer entfernten Elternadresse samt gelöschter Entscheidung lässt sich die frühere Person oder eine damalige Ablehnung nicht mehr sicher zuordnen. Bis zur neuen Freigabe bleiben die geprüften Kinderfunktionen eingeschränkt. Der fehlende separate Dokumentnachweis zur Vereinsprüfung und die Abweichung zur Inhaberrolle bleiben als Teilbelege erfasst.

## 15.12.2026 · Runde 23 · Vereinsabläufe, App-Abgleich und Wiederholungen

Lokal reproduziert und mit Gegenprobe behoben waren die Aufnahme trotz Widerruf, ein weiter nutzbarer Kartencode, ein gesperrter Erinnerungslink, die offene Flutter-Detailseite nach Statuswechsel, eine falsche Antragsfrist und eine unzutreffende Erfolgsanzeige bei abgewiesener Modelllöschung. Die öffentliche Stellenansicht enthielt unnötige interne Felder. Der mobile Status zählte fremde Teamtermine und bestätigte nicht verarbeitete Aktionen. Die Offline-Warteschlange leerte sich vor der Antwort. Eine vorübergehende 408-Antwort blockierte erneute Versuche. Abgebrochene Auslieferungen konnten dauerhaft hängen bleiben. Ein abgelaufener Dateilink leitete bei HEAD um. Siehe [Prüfprotokoll](TEST_RESULTS.md).

Bekannte Grenzen bleiben bereits angezeigte Inhalte bis zur nächsten Aktualisierung, Gastformulare ohne Altersangabe und die Anzeige eines offenen Löschantrags ohne Termin in älteren Flutter-Versionen. Aus den lokalen Tests lässt sich kein Produktionsstand ableiten.

## 14.12.2026 · Runde 22 · Rechnungen, Vereinswechsel, Eingaben und Redaktion

Bei einem Webtitel zählt die Eingabegrenze UTF-16-Einheiten. Der Server zählt Unicode-Zeichen. Emoji nahe der Längengrenze können im Browser daher früher abgewiesen werden. Altclients ohne Bearbeitungsversion erkennen Konflikte bei Challenges weiterhin nicht zuverlässig.

Die Reparatur der Rechnungszuordnung gilt für neue Verknüpfungen. Historisch verwaiste Rechnungen bleiben zur Einzelprüfung offen. Bereits bekannte öffentliche Bild-URLs bleiben nach dem Zurückziehen eines Blogbeitrags abrufbar. Die Rücknahme betrifft die Veröffentlichung des Beitrags, RSS und Sitemap.

## 14.12.2026 · Runde 21 · Vereinsfinanzen, Organisation, Abos und Administration

**Reproduziert und lokal korrigiert.** Fehlende Finanzrechte verhinderten einzelne Aktionen, während die Webantwort weiterhin Buchungsdaten enthielt. Geprüfte Zahlungs- und Bankdaten sind gefiltert. Zusätzliche Kontrollen verhindern unzulässige Statusänderungen an Förderungen und Rechteänderungen an Benutzerkonten. Bei Ressourcen wurden fehlende Zeitfenster und Konflikte über verschiedene Zeitzonen hinweg akzeptiert. Diese Fälle sind nun mit Tests abgedeckt.

Beim Abo konnten zwei offene Aufträge denselben letzten Gutscheinplatz belegen. Offene Reservierungen zählen nun gegen das Limit. Eine bezahlte Verlängerung aktualisiert das Laufzeitende. Die Sperrwirkung unter echter paralleler MariaDB-Last bleibt ungeprüft. Dauerhaft offene Aufträge können einen Gutscheinplatz weiterhin binden. Details und Testumgebungen im [Testprotokoll](TEST_RESULTS.md).

## 14.12.2026 · Runde 20 · Konten, Vereinsverwaltung, Finanzen und Marktplatz

**Bestätigt und lokal korrigiert.** Zwei Kaufversuche reservierten zuvor beide das letzte Stück ohne Lagerzeile. Ein Berechtigungsfilter erzeugte im Web für mehrere Vereine ein Objekt und unterbrach die Mitgliederansicht. Die SEPA-Auswahl endete nach 60 jüngeren Rechnungen. Beim Ändern einer Kassenbuchung ohne Belegfeld wurde die Verknüpfung geleert. Befristete Rechte konnten um die lokale Zeitverschiebung abweichen.

**Offen.** Vorher öffentlich gespeicherte Profilbilder und Miniaturen können unter bekannten Links erreichbar bleiben. Die Zugriffsprüfung für neue Uploads verschiebt diese alten Dateien nicht. Vor einer produktiven Freigabe den Bestand und ggf. CDN-Kopien prüfen. T45-04 ist unvollständig, weil Aufgaben keine Jahres-ID tragen und im Jahresbericht Aufgaben und Sitzungen fehlen. Der Fördermittelprozess ist in App und API vorhanden, für das Web fehlt der vollständige Ablauf. Siehe [Prüfprotokoll](TEST_RESULTS.md).

## 14.12.2026 · Runde 19 · Vereinsbeiträge, Sportkarte, Sponsoren und Gastzugang

**Lokal reproduziert und behoben.** Die taggenaue Berechnung berücksichtigte den Austritt bei zwei Beispielmitgliedern nicht und ergab zusammen 53,98 statt 24,00 Euro. Eine bereits bezahlte Rechnung wurde in Flutter in zwei Schritten gespeichert. Bei einem Fehler im zweiten Schritt konnte eine falsche offene Forderung entstehen. Im Vereinsprofil verschwand der aktive Tarif, wenn keine Änderung mehr möglich war. Die öffentliche Sportsuche konnte über verborgene Teams Treffer liefern.

Im synthetischen Test konnte ein zweites Konto einen kopierten, noch signierten Projektlink verwenden. Die beiden Gastformulare scheiterten vor der Modellbindung mit HTTP 500. Im anschließenden Verarbeitungspfad fehlte eine Bestätigung der E-Mail-Adresse. Korrekturen und Gegenproben sind in [Modul 15](qa/module-15.md) und [Modul 19](qa/module-19.md) belegt. Es gibt daraus keinen Nachweis eines Missbrauchs im Betrieb.

**Weiter prüfen.** Alte Gaststatuslinks haben weiterhin kein automatisches Ablaufdatum. Im isolierten Werbeaufbau waren Kopfzeilenlogo und Zeitverlaufsbalken nicht abschließend visuell beurteilbar. Das Werbemotiv selbst wurde nach dem Laden erneut geprüft. Bei alten App-Versionen kann für Projektdateien eine zusätzliche Webanmeldung nötig sein.

## 14.12.2026 · Runde 18 · Vereinsanträge, Teams, Benachrichtigungen und Lernstudio

**Lokal korrigiert.** Die App konnte beim Ändern des Mitgliedsstatus weitere Felder neu schreiben. Eine zwischenzeitliche Änderung wurde nicht pro Datensatz gemeldet. Die neue Web- und App-Aktion vergleicht den vorherigen Status. Ein abgelehnter Antrag konnte aus der Benachrichtigung wieder in die Liste führen. Der Weblink verwendet jetzt den zugehörigen Verein, falls dessen ID vorliegt. Beim Speichern einer Qualifikation meldete Flutter einen asynchronen Rückgabewert in setState. Die erneute Abfrage läuft jetzt getrennt.

Die Gerätezuordnung beim Kontowechsel, die erneute Rechteprüfung vor Push-Versand und die Sonntagsruhe sind lokal korrigiert. Im Teamprofil wurden private Felder entfernt und Wechsel ohne Quellrecht blockiert. Im Lernstudio wurden ungültige Prozentwerte und nicht abrechenbare Null-Euro-Bestellungen abgefangen. [Testprotokoll](TEST_RESULTS.md).

**Offene Nachweise.** Gerätetests für Push, parallele Einlösung eines Gutscheins und konkurrierende Datenbanktransaktionen auf MariaDB fehlen. Ein Link zu Vereinsaufgaben öffnet den Aufgabenbereich ohne Hervorhebung der Einzelaufgabe. Die vollständige Gegenprüfung von Web- und App-Masken im Lernstudio steht aus.

## 14.12.2026 · Runde 17 · Community, Trainer, Vereine und Mitglieder

**Lokal korrigiert und nachgeprüft.** Abgelaufene Stories blieben in der geöffneten Ansicht sichtbar. Öffentliche Vereins- und Teamdaten enthielten interne Felder. Bei Adressänderung konnte eine abgelehnte Vereinsprüfung erneut starten. Fremde Vorlagen ließen sich kopieren. Der Mitgliederimport erlaubte ungültige Kalenderdaten, ließ Platzhalter stehen und konnte beim erneuten Laden externer Mitglieder scheitern. Bei Interessenten fehlte der Vereinsleitung die Bearbeitung, weitere Seiten waren im Web unerreichbar. Siehe [Testprotokoll](TEST_RESULTS.md).

**Offen.** Frühere öffentliche Story-Dateien werden durch die geschützte Auslieferung neuer Uploads nicht rückwirkend entfernt. Eine Trainervertretung endet nicht automatisch zum angegebenen Datum. Die Rollenvergabe bei Antrag und Registrierung weicht vom Prüfkatalog ab. Die bisherige Produktlogik blieb bestehen.

## 14.12.2026 · Runde 16 · Chat, Training, Vereinskommunikation, Veranstaltungen und Mitfahrten

**Reproduziert und lokal korrigiert.** Nach einer verlorenen Antwort konnten beim erneuten Senden im Web zwei Nachrichten entstehen. Vorher konnte beim Austritt auch die Gruppe der verbleibenden Person gelöscht werden. Flutter zeigte nach Blockieren das Eingabefeld bis zum erneuten Öffnen und bei 390 × 844 Pixeln liefen beide Aktionsmenüs über. Im Training verdrängten spätere Abwesenheiten den heutigen Status. Ein altes Protokoll erlaubte dem früheren Trainer weiterhin Zugriff. Ein eigener Entwurfstitel wurde durch den Titel des Plans ersetzt.

**Vereinskommunikation.** Neuere Entwürfe konnten veröffentlichte Mitteilungen aus der sichtbaren Liste verdrängen. Eine Person mit Bearbeitungsrecht konnte eine geplante Veröffentlichung durch Speichern als Entwurf aufheben. Das gilt jetzt als geschützte Änderung der bisherigen Freigabe. Die Serverprüfung für Stimmen und die angezeigte Stimmberechtigung greifen auf denselben Empfängerkreis zurück. Der Newsletter zeigte einen Platzhalter und berücksichtigte die Sperrliste bei der angekündigten Anzahl nicht.

**Kapazität.** Parallele Schreibvorgänge verursachten bei SQLite Sperrfehler bis zur nachgelagerten XP-Verbuchung. Warteliste, Ersatz und Absagen ließen unzulässige Kombinationen zu. Die neuen Tests belegen das korrigierte Verhalten mit lokalen Daten. Für MariaDB ist das Verhalten weiterhin ungeprüft.

## 14.12.2026 · Runde 15 · Dateien, Ernährung, Kurse und Elternfreigaben

**Bestätigt und lokal behoben.** Bei Teamdateien fehlte die Vereins-ID für die Berechtigungsprüfung. Beim Upload fehlte die im Web gewählte Zielgruppe. Bei blockierter Zwischenablage war ein erstellter Link nicht sichtbar. Ordnernamen verschwanden am Tablet und Flutter-Menüs liefen über. Mehrere Portionsgrößen verwendeten den alten Nährwert. Der Flutter-Erfassungsbutton konnte nach dem ersten Laden deaktiviert bleiben. Neue Kursvideos lagen auf öffentlichem Speicher. In Aufgaben fehlte die Fälligkeit. Widerrufene Elternbeziehungen konnten über ältere Felder weiterwirken. Der Bestätigungsdialog zeigte einen Platzhalter und blieb nach Erfolg geöffnet. [Tests und Gegenproben](TEST_RESULTS.md).

**Offene Bestandsfragen.** Frühere Freigaben, alte Mediendateien und früher widerrufene Zuordnungen wurden in dieser Runde nicht verändert. Das lesende Medienkommando ermittelt Speicherklassen, keine HTTP-Erreichbarkeit. Die Zahl betroffener Produktivdaten ist unbekannt. Die Wirkung eines abgebrochenen Rückwegs nach Speicherung der Datei ist noch nicht geprüft.

## 14.12.2026 · Runde 14 · Feed, Support, Finanzen, Mitfahren und Versand

**Lokal bestätigt und korrigiert.** Ein Konto eines anderen Vereins konnte ein Teambild per Direktlink sehen, obwohl der Beitrag selbst gesperrt war. Neue geschützte Medien werden privat gespeichert. Ein zu früh entferntes Original oder ein Verweis auf einen Entwurf nach abgebrochenem Bildersatz sind durch serverseitige Fehlertests belegt und korrigiert. Der Status älterer unveränderter Medien auf einem produktiven Speicher ist unbekannt. Die Korrektur migriert sie nicht.

**Lokal bestätigt und korrigiert.** Bei ausbleibender Bestätigung fehlte beim Support der Schutz vor doppelter Übermittlung. In Flutter gab die Aktualisierung nach einer Antwort einen Future aus dem setState-Aufruf zurück. Der verbundene Test hat die Assertion vor der Korrektur ausgelöst und anschließend bestanden. Die Quelltextprüfung fand das Muster an 46 weiteren Stellen in 35 Ansichten. Vier davon sind einzeln mit simuliertem Fehler und Wiederholung abgedeckt. Die Quelltexttreffer sind keine 46 nachgestellten Vorfälle.

**Weitere lokal bestätigte Fehler.** Teilzahlungen waren in der Mitgliederübersicht nicht einzeln erkennbar. Beim Einstieg über Rechnungen fehlten die Vereinskonten. Die App ließ Sendungen ohne Link aus und bei Teillieferung war eine unzulässige Stornierung auswählbar. Nachweise und Grenzen stehen in [TEST_RESULTS.md](TEST_RESULTS.md).

## 14.12.2026 · Runde 13 · Termine, Wettkampf, Sport-Matching, Mitfahrten und Bewerbungen

Die bislang getrennten Wege für die Vergabe des letzten Platzes bei Terminen sowie die aktive Anzeige einer abgesagten Teilnahme wurden lokal korrigiert. Die Webansicht fehlte für die bestehende Abstimmungsfunktion. Beide Clients verwenden nun dieselben Abstimmungsdaten. Frühere Hinweise zu fehlenden Serienkennungen und Check-in-Endpunkten im [Vertrag zur Sichtbarkeit](EVENT_VISIBILITY_CONTRACT.md) wurden mit dem aktuellen Code abgeglichen. Fehler bei Fahrt-Ortszeit, Sichtbarkeit voller Sportangebote, gleichzeitiger Chatanfrage und überholtem Bewerbungsstatus wurden lokal nachgeprüft. Gleichzeitige Datenbankschreibvorgänge bleiben ungeklärt.

## 14.12.2026 · Runde 12 · Vereinskalender, Wettkampf, Recruiting und Mitfahrten

**Bestätigt und lokal behoben.** Im Browser konnte der Test weder eine Frist öffnen noch von „Nächste Termine“ im ausgewählten Vereinskalender bleiben. Die Flutter-Kalenderliste bot keine Terminaktion. Das Detail verwendete einen standardmäßig ausgeblendeten Seitenkopf. Bei verweigertem Abruf blieb der alte Titel sichtbar. Neue Gegenproben prüfen erfolgreichen Abruf, 403, erneuten Versuch sowie die Rückkehr. In der Monatsansicht ragte eine lange Wochentagsbezeichnung bei 768 Pixeln und 150 Prozent Schrift vier Pixel über den rechten Rand. Das Raster richtet sich jetzt nach der verfügbaren Breite.

**Bestätigte Rechtefehler.** Die mitlesende Rolle erhielt interne IDs aus der Aufstellung. Bei Bewerbungen erhielten vier statt zwei Empfänger eine Meldung und eine direkte Änderung war trotz fehlender Einsicht möglich. Bei Fahrten konnten frühere Zuordnungen oder eine gültige Beziehung in einem anderen Verein Zugriff gewähren. Die Gegenproben sind in den Berichten zu [Wettkampf](qa/module-13.md), [Recruiting](qa/module-16.md) und [Mitfahrten](qa/module-05.md) dokumentiert. Das Verhalten unter konkurrierenden MariaDB-Transaktionen bleibt offen.

## 14.12.2026 · Runde 11 · Fehlende Bestätigungen und Vereinsrechte

**Lokal behoben** · Bei einem zweiten Versand lieferte der bisherige Antwortspeicher für bereits geänderte Challenges und Vereinsaufgaben den alten Titel. Eine abgewiesene Erstanfrage konnte eine Korrektur blockieren. Nach einer Unterbrechung fehlte den Formularen eine stabile Kennung. Im Vereinsupload waren trotz abschließender Ablehnung bereits zwei private Dateien verknüpft. Tests vor und nach den Korrekturen sind in [TEST_RESULTS.md](TEST_RESULTS.md) dokumentiert.

**Grenzen** · Der neue Schutz deckt die geprüften Neuanlagen und Kommentare mit unveränderter Eingabe im selben Formular ab. Ein kompletter Neustart, abgelaufene Bestätigungen, externe Zustellfehler, Wiederholung des eigentlichen Dateitransfers nach verlorener Antwort und harte Prozessabbrüche zwischen Dateiablage und Bereinigung brauchen eigene Tests. Die sichtbaren Standmeldungen gelten für die lokale Kopie.

## 14.12.2026 · Runde 10 · Challenges und Auszeichnungen

**Lokal behoben** · In `ChallengeController.php` konnte sich der Zeitraum nach einer Absage weiter verändern. Eine erste Teilwoche vor Montag wurde falsch gezählt. In der Webansicht konnte eine leere Datumsauswahl auf heute zurückfallen. Bei langen Diskussionen fehlten die neuesten Kommentare. In `badges_center_screen.dart` wurden frühere XP-Kontostände zusammengezählt und als Zuwachs angezeigt. Nachweise und Grenzen in [TEST_RESULTS.md](TEST_RESULTS.md).

**Offene Prüfungen** · Die Doppelklickprüfung belegt keine Wiederholungssicherheit bei einer verlorenen Serverantwort nach dem Anlegen oder Kommentieren. Dafür liegt hier kein bestätigter Fehler vor. SQLite bildet parallele Schreibsperren der produktiven Datenbank nur eingeschränkt ab.

## 14.12.2026 · Runde 9 · Vereinsaufgaben in Web und App

**Lokal behoben und nachgeprüft.** Veraltete Änderungen innerhalb derselben Sekunde konnten kollidieren. Ein Vergleich der bearbeiteten Aufgabenfelder unter einer Datenbanksperre und der erwartete eigene Status schützen jetzt vor Überschreiben. Die Auswahl der Kalenderereignisse beachtet deren Sichtbarkeit. Nach dem Verlust von Rechten bleibt kein bearbeitbarer Dialog mit alten Daten offen. Die Cockpit-Verweise behalten den richtigen Verein und das Ziel bei. Belege in `ClubTaskApiTest.php`, T24-01 bis T24-12, T37-05 und `club_task_editor_test.dart`. [Protokoll](TEST_RESULTS.md).

**Noch zu prüfen.** Die SQLite-Tests prüfen veraltete Zustände. Das Verhalten gleichzeitig wartender MariaDB-Verbindungen ist damit nicht gemessen.

## 14.12.2026 · Runde 8 · Navigation und Vereinsaufgaben

Lokal reproduziert und korrigiert wurden doppelte oder fehlende Menümarkierungen, verlorene Unteransichten in Flutter, nicht aufgelöste Sprachschlüssel und ungesicherte Entwürfe. Der Speicher- und Uploadfehler ließ sich in zwei Phasen nachstellen. Das Formular hatte bis zum Uploadabschluss keinen belastbaren Hinweis auf die gespeicherte Aufgabe. Beim Web-Klick auf die API-Vorschau erschien 401. Die Webvorschau nutzt jetzt die Sitzung des Browsers.

Der alte Dateilink lieferte nach Entfernen des Anhangs weiterhin 200. Eine allgemeine Freigabe für eine persönliche Aufgabe war möglich. Beide Fälle sind lokal abgesichert. Ob in einer laufenden Umgebung vorab entfernte Dateien ohne Zuordnung existieren, ist ungeklärt. [Tests und Abgrenzung](TEST_RESULTS.md).

## 14.12.2026 · Runde 7 · Web und Flutter

**Lokal korrigiert.** Wechsel der Seitenleiste ließ das alte Vereinsformular offen. Gespeicherte Ansichten konnten den ausgewählten Verein intern wechseln. Bei fehlender Zusatzberechtigung fiel das ganze App-Cockpit aus. Eine falsche Antwort konnte dort den Aufgabenbereich eines anderen Vereins öffnen. Im Web fehlte das Linkziel bei der Rechnungssuche. Hinweise zum Nachweis stehen in [TEST_RESULTS.md](TEST_RESULTS.md).

**Verbleibende Bediengrenze.** Beim Wechsel geht ein nicht gespeicherter Entwurf der bisherigen Ansicht verloren. Die gespeicherten Datensätze bleiben erhalten. Die Onlineversion wurde in dieser Runde nicht geprüft.

## Lokale Nachprüfung vom 14.12.2026 · Runde 6

**Lokal reproduziert und behoben.** Beim Wechsel auf das Design Arena in einer älteren Websitzung wurde die in der App bereits widerrufene Anzeigenpersonalisierung wieder aktiv. Jetzt senden Web und App nur geänderte Felder. Der Server übernimmt sie auf Grundlage des aktuellen Kontostands und lässt andere Felder unverändert. Vorher scheiterten fünf von sieben Serverprüfungen in SettingsIsolationTest. In Flutter konnten alte Datenschutzwerte mitgesendet werden, nicht bestätigte Meldungsoptionen wurden lokal gespeichert und ein abgewiesenes Fußmenü ließ sich nicht erneut speichern. Die Startansicht behielt nach dem erneuten Abruf desselben Kontos die alte Navigation. Ein eigener Widget-Test bestätigte den Fehler. Im geschlossenen Webmenü konnte der Fokus verschwinden. Symbolzeichen standen zusätzlich im zugänglichen Linknamen. Die neuen Regressionstests sind im [Protokoll](TEST_RESULTS.md) dokumentiert.

## 14.12.2026 – Im Testsystem behobene Fehler in Lernraum und Kurskauf

Web lieferte gespeicherte Privatnotizen nicht aus. Die API zeigte eigene Notizen bei entzogenem Zugriff in einer Vorschau. Die App zeigte keine Antworten der Kursleitung und öffnete bestehende Abgaben mit leeren Feldern. Im Web fehlten Punkte in der Lernansicht und eine Bewertung mit null Punkten verschwand beim erneuten Bearbeiten. Der Server akzeptierte mehr als die ursprüngliche Höchstpunktzahl. Das Stornieren einer offenen oder zusätzlichen Bestellung konnte einen gültigen Zugang entziehen.

Die Fehler sind lokal korrigiert und mit Rückfalltests dokumentiert. Physische Geräte, echte Zahlung und Rückerstattung, Medienwiedergabe, paralleler Rechteentzug auf MariaDB, Screenreader und externe Benachrichtigungen bleiben offen. Siehe [Prüfprotokoll](TEST_RESULTS.md).

## 14.12.2026 – Vierte Prüfung, lokal reproduziert und korrigiert

- Das Neuladen eines Trainingsentwurfs verschob 10:30 Uhr in Paris im Winter auf 11:30 Uhr. Der Browser zeigt nach der Korrektur die ursprüngliche Uhrzeit. Der Hinweis bei einem wegen offener Rechnungen gesperrten Teamaustritt blieb hinter dem Dialog verborgen. Er erscheint jetzt im Dialog.

- Chatkopf meldete in einem Fall fünf ungelesene Einträge bei nur einer sichtbaren Nachricht. Große Challenge-Listen verdrängten private Einladungen und Entwürfe aus der Auswahl.
- Beim Wechsel des Profilreiters fehlte die Sportartenliste. Ein Niveauwechsel konnte private Sportarten veröffentlichen. Über verknüpfte Skills und Suchtreffer waren Rückschlüsse auf ausgeblendete Sportarten möglich.
- Ein Teambeitritt konnte eine bestehende Trainerrolle und das ursprüngliche Eintrittsdatum überschreiben. Ein laufendes Ausschlussverfahren sperrte einzelne Aufnahmewege nicht. Bei Teamaustritt fehlten Rechnungen über die Mitgliedszuordnung.
- Drei Ursachen betrafen die Testumgebung. Die globale KI-Abschaltung verhinderte Tarifprüfungen. Lokale PHP-Startmeldungen störten die SMTP-Testadresse und der getrennten SQLite-Verbindung fehlte die Kontingenttabelle. Die Korrekturen beschränken sich dort auf Tests. [Nachweise](TEST_RESULTS.md).

## 14.12.2026 – Dritte lokale Prüfung

- Der separate Wasser-Endpunkt erzeugte bei Wiederholung einen weiteren Datensatz. Bei abgerissener Antwort konnte das Webformular gesperrt bleiben. In Flutter konnte die Rücknahme nach einem Tageswechsel den falschen angezeigten Wert verändern. Lokal korrigiert und mit Web-, Widget- und API-Tests geprüft.
- Eine bezahlte Rechnung wurde bereits vor der Prüfung eines wiederholten Auftrags abgelehnt. Abweichende Teilzahlungen mit demselben Schlüssel konnten wie eine Bestätigung erscheinen. Lokal korrigiert. Zwei gleichzeitige PHP-Prozesse auf SQLite DEFERRED reproduzierten zudem einen Sperrfehler. Nach der Korrektur erhielten in zehn von zehn Versuchspaaren beide Prozesse denselben Beleg. Für MariaDB fehlt ein entsprechender Nachweis.
- Ein über Mitternacht laufender Termin konnte in der Kalenderansicht auftauchen und in der Liste bereits unter Vergangenes fallen. Web-, API- und Flutter-Grenzfalltests prüfen die Korrektur. Ein fester Geräteversatz allein sagt weiterhin nichts über andere Zeitumstellungen aus.

## 14.12.2026 – Abgleich zwischen den Modulen

Lokal behoben und mit Regressionstests geprüft sind der abweichende Menü-Zugriff auf die Abo-Verwaltung, ein überlaufendes Challenge-Badge bei großer Schrift, der zugängliche Name der Wiederholung im Gym Mode und die Anzeige des alten Mitgliedschaftsbereichs beim Vereinswechsel. Beim Wechsel in der Flutter-App prüft ein Widget-Test ausdrücklich die Ladezeit und den abgelehnten Zugriff.

Ein Durchlauf der Moderation am Smartphone überschritt beim Laden der Verwaltungsseite 15 Sekunden. Die unveränderte Prüfung bestand anschließend auf allen drei Bildschirmgrößen. Eine eindeutige Ursache für die Verzögerung ist noch nicht belegt.

## 14.12.2026 – Fehlende Ziele in der globalen Suche

Bestätigter Codebefund auf `c7b9165e1`. In `SearchModuleCatalog` gab es eine ungenutzte Rollenprüfung für Mitfahrten, aber keinen entsprechenden Eintrag. Familienkalender, Benachrichtigungen, Übungsbibliothek, Trainingsverfügbarkeit und Tarife waren ebenfalls keine direkten Suchziele. Flutter ignorierte unbekannte Schlüssel. Im Arbeitsstand für Web und aktualisierte Flutter-Clients ergänzt, ohne die neuen Ziele an ältere App-Versionen zu senden.

## 13.12.2026 – Airmius Gym Mode

Behoben im Arbeitsstand auf Basis von 8464089ca. LogCreate.vue und useTrainingLogCreateForm.js kopierten nach dem letzten Satz einen neuen Satz und zählten offene Sätze beim Volumen. Der Flutter-Livebildschirm ersetzte beim Austausch die komplette Übung einschließlich bearbeiteter Sätze. Beide Pausenanzeigen zählten Timer-Aufrufe, wodurch die Anzeige nach Unterbrechungen abweichen konnte.

## 13.12.2026 – Trainer-Cockpit T15-02

T15-02, Codebefund am 13.12.2026. Die Rollen-Klickanleitung 6.1 nannte das Cockpit, in useAirmiusShellNavigation.js fehlte der direkte Eintrag unter Mein Sport. Eintrag ergänzt, Live-Abnahme offen.

## 13.12.2026 – Lokaler Start mit Dotenv blockiert

Beim Studio-Test auf Basis `3326dfbe5` meldete Dotenv einen ungültigen Variablennamen in der lokalen Umgebung. Bestätigt für den ersten PHPUnit-Start, keine Aussage zum Hosting. Eine isolierte leere `.env.testing` ermöglichte den Test ohne Änderung der lokalen `.env`.

## Behobene Flutter-Fehler

Am 12. Dezember 2026 auf dem QA-Ausgangsstand `e35db6136` mit Widget-Tests nachvollzogen.

- Fehlgeschlagene Push-Registrierungen konnten nach erfolgreicher Anmeldung eine typbedingte Folgeausnahme auslösen. Ein verspäteter Push-Token umging beim Wiederholungsversuch das Speichern der bereits erteilten Zustimmung.
- Schrittüberschriften im Sitzungsformular, Sammelaktionen und das Auswahlfeld der Website-Anfrage liefen bei schmaler Anzeige oder großer Schrift über. Auf einem Smartphone konnte auch das Menü für zusätzliche Profilaktionen unten überlaufen.
- Der Mitgliedseditor verwendete bereits freigegebene Text-Controller während der Schließanimation. Das Rechnungsformular meldete einen verdeckten Material-Hintergrund für einen Schalter.
- Der Sponsor-Arbeitsbereich zeigte ohne Organisationsauswahl den Prüfstatus nicht an. Hinterlegte Korrekturhinweise waren im Arbeitsbereich nicht sichtbar. Beim Verein fehlte der Einstieg ins persönliche Sport-Matching. [Testergebnisse](TEST_RESULTS.md).

## Webabnahme nach dem PDF-Prüfkatalog (12. Dezember 2026)

- **T03-08, bestätigt und lokal korrigiert.** Die globale Suche interpretierte Eingaben wie `%_` als Platzhalter und lieferte fachlich unpassende Treffer. Die Suche behandelt beide Zeichen jetzt als Teil des Suchbegriffs. Überlange Begriffe zeigen die zulässige Länge an. Drei Chromium-Läufe bestätigten die Rückmeldungen und die erwartete Zahl der Anfragen.
- **T48-01, bestätigt und lokal korrigiert.** Der Dialog für die manuelle Mitgliedsbeitragsüberweisung zeigte bei einer Teilzahlung die ursprüngliche Rechnungssumme. Er zeigt nun den noch offenen Betrag an. Zwei unabhängige Browser-Sitzungen bestätigten die 70 € nach einer Teilzahlung von 10 € auf eine Rechnung von 80 €.
- **T37-01, bestätigt und lokal korrigiert.** Die Vereinsbewerbung bot eine allgemeine Anfrage an. Bei einem Verein ohne veröffentlichte Mitgliedschaftstypen blockierte das Webformular dennoch den nächsten Schritt mit einer Pflichtfeldmeldung. Die allgemeine Anfrage bleibt in diesem Fall möglich.
- **T37-10, bestätigt und lokal korrigiert.** Das Trainer-Cockpit bezog den neuen Feedbackverlauf bei offenen Rückmeldungen nicht ein. Die Warteliste berücksichtigt jetzt, wer zuletzt geantwortet hat. Ein erneuter Beitrag des Sportlers öffnet den Eintrag wieder.
- **T48-02, bestätigt und lokal korrigiert.** Ein betroffener Beitragsautor konnte gegen die Entfernung über die Webroute keinen Einspruch einlegen und erhielt eine 403-Antwort. Die Web-Korrektur verknüpft Entscheidung, Nachricht, Einspruch und Ergebnis mit demselben Fall und schützt die private Entscheidung vor unbeteiligten Konten.
- **T48-03, bestätigte Lücke der Weboberfläche, lokal ergänzt.** Vereinsverantwortliche mit Bearbeitungsrecht erreichen den auf dieses Mitglied beschränkten Widerruf jetzt in der Mitgliederverwaltung.
- **T02-07, Altbefund aus dem PDF vom 28. November.** Eigene Datenauskunft und Berichtigung wurden in der isolierten Web-Serverprüfung bestätigt. Die im PDF erwartete nachvollziehbare Anzeige eines Bearbeitungsstatus muss noch im Browser abgeglichen werden. [Prüfmatrix](qa/airmius-web-pruefmatrix.csv)

## Live-Ehrenamtsauftrag meldete offene Abnahmepunkte trotz bestandener Prüfungen

**Bestätigt, lokal korrigiert am 12. Dezember 2026.** Der erste Live-Auftrag stoppte bei der Validierung von Plantextfeldern. Bei der Wiederholung führte die alte Bürositzung bereits die korrigierten Browserprüfungen aus. Der Planungskatalog in dieser Sitzung beschrieb deren Rollenabdeckung und Bildschirmgrößen jedoch unvollständig. Die Planvalidierung verarbeitet jetzt längere Erläuterungen und fehlende optionale Felder. Der Profilkatalog beschreibt die tatsächlich geprüften Fälle. Ein vorhandener offener Projektauftrag kann mit diesem Katalog neu geplant werden. [Prüfnachweis](TEST_RESULTS.md#12-dezember-2026--live-ehrenamtsauftrag-im-virtuellen-büro)

## Projektauftrag blieb trotz aktiver Codex-Anmeldung gesperrt

**Bestätigt und lokal korrigiert am 12. Dezember 2026.** Die Codex-CLI lag innerhalb des registrierten Windows-Desktop-Pakets, während der normale Windows-PATH keinen passenden Eintrag enthielt. AI Office findet diese Installation jetzt und prüft die Anmeldung auch im geöffneten Projektauftrag. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--codex-verbindung-bei-projektaufträgen)

## AI Office zeigte den allgemeinen Auftragsabschluss ohne sichtbares Prüfprofil

**Bestätigt, lokal korrigiert (12. Dezember 2026).** Ein Auftragstext zum Ehrenamt stand über einem bestandenen Lauf für die Web-Grundfunktionen. Der Verlauf zeigte „Abgeschlossen“, obwohl die Prüfnachweise Gastweiterleitung, Sportleranmeldung und Vereinszugriff belegten. Die Detailansicht und der exportierte Bericht nennen jetzt das tatsächlich gewählte Profil. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--ehrenamtsangebot-und-bewerbungen-im-browser)

## Automatische Mitarbeiterzuweisung in AI Office

**Bestätigt, lokal korrigiert (12. Dezember 2026).** Unter Node 24.22.3 schlug der Start eines Airmius-Auftrags ohne vorgegebene Mitarbeiter-ID beim Binden der leeren ID an SQLite fehl. Der lokale Nachtest bestand über „Neuer Auftrag“ mit automatischer Zuweisung. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--ai-office-zuweisung-und-ehrenamtsangebote)

## Nachrichtenanfrage verschwindet aus der Liste beim Öffnen

**Bestätigt, lokal korrigiert (12. Dezember 2026):** Der Anfragefilter sprang nach dem Öffnen einer ausstehenden Direktnachricht auf „Alle“, während offene Anfragen dort ausgeschlossen werden; dadurch zeigte die Liste einen irreführenden Leerzustand neben der geöffneten Anfrage. Lokal bleibt der Anfragefilter aktiv und nach Annahme wird auf „Alle“ gewechselt. Desktop, Tablet- und Smartphone-Browserprüfung bestanden; Flutter und Live-Deployment offen. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--nachrichtenanfrage-auf-tablet-und-smartphone).

## Chat-Avatare bei fehlgeschlagenem Bildladen

**Bestätigt, lokal korrigiert (12. Dezember 2026):** Im Webchat zeigten Profilbilder bei absichtlich blockierter Bildquelle ein defektes Bildsymbol. Der lokale Stand zeigt stattdessen Initialen und wurde im isolierten Desktop-Browserlauf geprüft. Andere Geräte, erfolgreiche Bilder und Flutter bleiben offen. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--avatar-fallback-und-chat-handbuch).

## Privatsphäre-Speicherbestätigung im Web

**Bestätigt, lokal korrigiert (12. Dezember 2026):** Das Privatsphäre-Formular rief die Adress-Speicherfunktion auf, deren Rückmeldung nur im Adressbereich angezeigt wurde. Der lokale Stand zeigt eine eigene Rückmeldung; der Erfolgsfall wurde in drei Web-Bildschirmgrößen und ein Validierungsfehler auf Desktop in vier Sprachen getestet. Weitere Fehlerarten, visuelle RTL-Abnahme und Live-Deployment sind offen. [Testergebnis](TEST_RESULTS.md#12-dezember-2026--sprach--und-fehlerprüfung-der-privatsphäre-rückmeldung).

Stand: 12. Dezember 2026. Ein bestätigter Produktfehler braucht einen nachvollziehbaren Beleg für abweichendes Verhalten. Für eine statisch belegte Dokumentationsabweichung reichen die widersprechenden Quellen. Testhindernisse und fehlende Freigaben werden im [Testprotokoll](TEST_RESULTS.md) beziehungsweise [Backlog](BACKLOG.md) geführt.

## Bestätigte offene Produktfehler

### UI-04 – Partnerschaftsbenachrichtigung öffnet die Anfrage nicht

Am 12. Dezember 2026 in der isolierten Browser-QA-Instanz mit synthetischen Konten reproduziert: Nach einer Sponsorenanfrage erhielt der Eigentümer von QA Verein A die Benachrichtigung „Neue Partnerschaftsanfrage“. Ihr Link führte nach `/teams?club_id=1&section=sponsors` zur Übersicht „Vereine & Teams“; dort war die konkrete Anfrage und keine unmittelbare Annahmeaktion sichtbar. Die Benachrichtigungs-URL wird in [SponsorPartnershipService.php](../app/Services/SponsorPartnershipService.php) erzeugt. Ob und über welchen anderen Weg der Verein die Anfrage bearbeiten kann, ist noch zu prüfen. [Testprotokoll](TEST_RESULTS.md#12-dezember-2026--vereinsbenachrichtigung-für-eine-sponsorpartnerschaft).

Codeprüfung: Der vorhandene Entscheidungsdialog liegt in der globalen [Sponsorenverwaltung](../resources/js/Pages/Auth/Dashboard/Sponsors/Index.vue); deren [Controller](../app/Http/Controllers/SponsorController.php) verlangt globale Verwaltungsrechte. Lokal wurden eine vereinsbezogene Freigabeseite und eine Liste mit serverseitiger Vereins- und Rechteprüfung ergänzt. Neue Benachrichtigungen zielen auf die Anfrage, alte Links leiten zur Liste weiter. Annahme, Ablehnung, ein neuer Benachrichtigungsklick, gefüllte Liste und Vereinslink wurden mit Testkonten geprüft; URL und Mandantengrenze zusätzlich automatisiert. **Offen:** Die mobile Anwendung, weitere Bildschirmgrößen, Sprachen und Assistenztechnik sind nicht manuell nachgeprüft. [Testprotokoll](TEST_RESULTS.md#12-dezember-2026--neue-sponsoring-benachrichtigung-und-ablehnung).

## Behobene Produktfehler aus dem Browser-Audit

### UI-01 – Cookie-Schaltfläche überdeckt Teil des Passwort-Links

Am 12. Dezember 2026 auf dem Ausgangsstand `fd3aa1548` mit Chromium bei 390×844 Pixeln reproduziert. Auf `/login` nach „Nur notwendige“ überdeckte die Cookie-Schaltfläche den linken Teil von „Passwort vergessen?“ auf 11×19 Pixeln. Auf Authentifizierungsseiten steht sie jetzt oben an der logischen Endseite. Im Nachtest gab es in keiner der zwölf Kombinationen aus Sprache und Bildschirmgröße eine Überdeckung. [Nachtest](TEST_RESULTS.md#12-dezember-2026--uiux-audit-der-kernabläufe).

### UI-02 – Cookie-Einstellungen auf der Passwort-Reset-Seite verdeckt

Am 12. Dezember 2026 auf dem Ausgangsstand `fd3aa1548` reproduziert. Nach der Cookie-Auswahl von der Anmeldung zur Passwort-Anforderung wechseln. Die Anmeldekarte lag auf einer höheren Ebene. Der Treffertest an der Mitte der Cookie-Schaltfläche erreichte sie in allen zwölf Kombinationen nicht. Die korrigierte Schichtung lässt das Öffnen des Cookie-Dialogs wieder zu. [Nachtest](TEST_RESULTS.md#12-dezember-2026--uiux-audit-der-kernabläufe).

### UI-03 – Sprachwechsel wird durch alten URL-Parameter überschrieben

Am 12. Dezember 2026 auf dem Ausgangsstand `fd3aa1548` reproduziert. Die Startseite mit `?locale=de` öffnen und über die Sprachauswahl zu einer anderen Sprache wechseln. Der Rücksprung verwendete weiterhin die alte Sprache aus der URL. Der Controller aktualisiert jetzt einen vorhandenen Sprachparameter und erhält die anderen Parameter. Alle vier Zielsprachen wurden über die sichtbare Sprachauswahl und auf der Folgeseite geprüft. [Nachtest](TEST_RESULTS.md#12-dezember-2026--uiux-audit-der-kernabläufe).

## Bestätigte Dokumentationsabweichungen

### D-01 – MVP-Rollenmatrix ohne Sponsor-Persona

Die [MVP-Rollenmatrix](AIRMIUS_ROLE_MATRIX_MVP.md) vom 8. Juli 2026 führt fünf Personas auf und verweist auf `AirmiusRoleMatrix` als technische Quelle. Die [aktuelle Matrix](../app/Support/AirmiusRoleMatrix.php) enthält zusätzlich `sponsor` mit eigenem Scope sowie den Plattformrollen `sponsor` und `sponsor_manager`. Der zugehörige [Unit-Test](../tests/Unit/AirmiusRoleMatrixTest.php) wurde in diesem Auftrag ausgeführt. Folgearbeit: [DOC-02](BACKLOG.md).

### D-02 – Event-Vertrag führt implementierte Pfade als Lücken

Der [Event-Sichtbarkeitsvertrag](EVENT_VISIBILITY_CONTRACT.md#known-gaps) nennt fehlende Serienreferenzen und einen fehlenden separaten QR-Check-in-Pfad. Der heutige [EventService](../app/Services/EventService.php) schreibt `recurrence_series_id` und hat einen Pfad zur Bearbeitung zukünftiger Serientermine. Die [API](../routes/api.php) registriert einen eigenen Endpunkt für Check-in-Tokens und Check-in-Aktionen. Der Quellabgleich bestätigt die Abweichung im Text. Die vollständige fachliche Abdeckung von Serienänderungen, Absagen und QR-Check-in wurde in dieser Phase nicht ausgeführt. Folgearbeit: [DOC-01](BACKLOG.md).

## Verdachtsfälle

Aus diesem Durchlauf liegen keine neuen unbelegten Produktbefunde vor. Die offenen Provider-, Geräte- und Staging-Prüfungen sind Nachweislücken. Bei einem neuen Verdacht betroffene Plattform, Rolle, Scope, erwartetes Verhalten und nächste Prüfung festhalten. [Testplan](TEST_PLAN.md).

## Historisch behoben oder abgelöst

| Befund | Letzter dokumentierter Stand |
| --- | --- |
| Fehlende beworbene GPX-Import-/Export-Endpunkte | Das November-Audit reproduzierte HTTP 405 für den Import. Der [GPX-Fixbericht](ux-review/gpx-fix.md) dokumentiert Implementierung und Nachtest. |
| Zwei fehlerhafte Login-Sperren-Tests | Der [Testfixbericht](ux-review/lockout-test-fix.md) dokumentiert die Korrektur des Fixture-Aufbaus und den gezielten Authentifizierungs-/Reset-Nachtest. |
| Zu geringer Kontrast bei primären Air-Buttons | Die [Air-Korrektur](ux-review/air-contrast-fix.md) dokumentiert Farbtoken und Kontrast für Normal- sowie Hoverzustand. Die Frontend-Suite einschließlich Kontrastvertrag lief in dieser Phase erneut. |
| Fehlende Zeitzone bei Dashboard-Events und inkonsistenter Club-Cockpit-Kalender | Im vorgefundenen [Web-QA-Bericht](Airmius_Web_QA_Ergebnis_2026-12-06.md) als lokal behoben dokumentiert. Der zugehörige lokale Anwendungsstand war bereits vorhanden. |

### UI-05 – Eventdetails enthalten bei Fremdsprachen weiterhin deutsche Texte

Am 12. Dezember 2026 mit synthetischem Sportlerkonto in der isolierten Browser-QA-Instanz auf der Eventdetailseite nachgewiesen: Bei EN, FR und AR bleiben unter anderem „Zusagen, unbegrenzt“, „Verspätet“ in der Statistik und „bis“ zwischen den Zeitangaben deutsch. Die fünf Teilnahme-Schaltflächen und der Teilnehmerstatus wurden im selben Arbeitsstand übersetzt und manuell nachgeprüft. Weitere Texte, andere Zustände und Flutter sind noch nicht vollständig geprüft. [Testprotokoll](TEST_RESULTS.md#12-dezember-2026--event-erstellen-und-teilnahme).

Nachtrag 12. Dezember 2026: Die oben genannten Angaben zu Zeitraum, Eventstatus, Sichtbarkeit und Teilnahme wurden lokal ergänzt und teilweise in vier Sprachen nachgeprüft. Weitere Texte, etwa Sportjahr und Rücknavigation, bleiben auf der Eventdetailseite bei Fremdsprachen teils deutsch; UI-05 bleibt daher offen. Details und Nachtestgrenzen: TEST_RESULTS.md, „Eventdetails: Sprachkorrektur“.

Nachtrag 19. Dezember 2026: Alle 61 fehlenden Übersetzungsschlüssel aus `resources/js/Pages/Auth/Dashboard/Events/Show.vue` und `resources/js/Components/Events/EventListView.vue` (inkl. „Zurück zu Events“, „Sportjahr“, „Historisch unzugeordnet“, „Anwesenheit geprüft und Training abgeschlossen“, „Abgeschlossen“, „Abgesagt“ etc.) wurden in `resources/js/lang/{de,en,fr,ar}.json` ergänzt und die verbliebenen deutschen Texte in `EventListView.vue` auf `$t(...)` umgestellt. Automatisierte Schlüsselprüfung zeigt 0 fehlende Schlüssel für DE/EN/FR/AR; ein erneuter Browser-Sichtcheck in allen vier Sprachen und Flutter-Nachtest stehen noch aus.

### UI-06 – Abgeschlossenes Training zeigt zusätzlich „Geplant“

Am 12. Dezember 2026 in der isolierten Browser-QA-Instanz nachgewiesen: Die Detailseite des synthetischen Testtrainings zeigt nach erfolgreichem Abschluss und Neuladen im Teilnehmerbereich „Anwesenheit geprüft und Training abgeschlossen“, im Kopf aber weiterhin „Geplant“. Ob der Kopf bewusst einen separaten Terminstatus darstellen soll, ist fachlich zu klären; die Kombination kann missverständlich sein. [Testprotokoll](TEST_RESULTS.md#12-dezember-2026--trainer-training-abschließen).

Nachtrag 12. Dezember 2026: Die Webdetailansicht zeigt im lokalen Arbeitsstand bei vorhandenem Abschlussdatum „Abgeschlossen“; ein abgesagter Termin behält im Code Vorrang. Browsernachtest und Regressionstest stehen in TEST_RESULTS.md. Listenansichten, abgesagte abgeschlossene Termine und Flutter sind noch nicht nachgeprüft; daher bleibt UI-06 für diese Bereiche offen.

Nachtrag 19. Dezember 2026: Die Statuslogik wurde lokal auch auf die Web-Listenansicht (`resources/js/Components/Events/EventListView.vue`) sowie die Flutter-Detailansicht (`mobile/airmius_mobile/lib/core/airmius_event_labels.dart` über `effectiveEventStatus` und `mobile/airmius_mobile/lib/screens/training_event_detail_screen.dart`) übertragen: `cancelled` hat überall Vorrang vor `completed_at`, und `completed_at` zeigt „Abgeschlossen“ statt „Geplant“. Manuelle UI-Abnahme auf echten Geräten/Browsern steht noch aus.

### UI-07 – Sichtbarkeit im mobilen Trainingsformular verborgen

Am 12. Dezember 2026 in der isolierten Browser-QA-Instanz mit synthetischem Sportlerkonto bei 390 × 844 CSS-px bestätigt: Die Auswahl „Sichtbarkeit“ und der Schalter zur Trainerbenachrichtigung waren im Webformular für die Trainingsdokumentation unterhalb des Tablet-Breakpoints ausgeblendet. Der ursprüngliche Playwright-Lauf blieb an der unsichtbaren Auswahl stehen. Im lokalen Arbeitsstand sind beide Felder auf kleinen Anzeigen sichtbar; der erneute Smartphone-Test sowie Desktop und Tablet bestanden. Die Vorgabewerte wurden nicht verändert. Nicht geprüft: echte Geräte, Flutter, weitere Sprachen, Schutzrechte Minderjähriger und vollständige Berechtigungsprüfung. Details in TEST_RESULTS.md; kein Deployment.

### UI-08 – Gleiche zugängliche Prüflinks bei mehreren Sponsorenanfragen

Am 12. Dezember 2026 im Quellcode der Vereinsliste bestätigt. Jeder Eintrag lieferte denselben zugänglichen Linknamen „Anfrage prüfen“. Lokal ergänzt der Link jetzt den Sponsornamen. Der Chromium-Test findet und öffnet „Anfrage prüfen – QA Sponsor B“ auf Desktop, Tablet und Smartphone. Mehrere gleichzeitig offene Einträge und Assistenztechnik wurden nicht separat manuell abgenommen. [Testprotokoll](TEST_RESULTS.md#12-dezember-2026--offene-sponsor-anfragen-und-canva-handbuch)
