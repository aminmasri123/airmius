# Airmius – Funktionen und Geschäftslogik

## 17.12.2026 · Teamtermine und persönliche Freigabe

Im Bereich **Alle Termine verwalten** legen Sportler eigene Termine standardmäßig privat an. Sie können einen Termin freiwillig einem Team zuordnen und für dieses Team freigeben. Zuständige Trainer sowie Personen mit `events.manage` oder `trainer_cockpit.view` im Teamkontext sehen freigegebene Termine schreibgeschützt; andere Teammitglieder und fremde Vereine erhalten sie nicht. Termine von Kindern lassen sich nicht für ein Team freigeben. Saison- und Wettkampfplanung bleiben für Berechtigte bestehen, sind aber kein Sportler-Einstieg. Betroffene persönliche Termine gehören zur Datenauskunft und werden bei der Anonymisierung entfernt.

## 15.12.2026 · Runde 49 · Kontozuordnung, Zahlungen und Verwaltung

Für Datensätze mit Kontonummer gilt die Kontozuordnung. Nur Gastdatensätze ohne Kontozuordnung können über eine bestätigte E-Mail-Adresse einbezogen werden. Nach einem noch unbestätigten Zahlungsvorgang bleibt der Auftrag offen. Abos, Sponsoring und Mailcenter unterstützen das Wiederfinden von Treffern auf späteren Seiten. [Fachfälle und Ausnahmen](qa/runde-49.md).

## 15.12.2026 · Trainerfreigabe und Arbeitsbereichwechsel

Anträge auf die allgemeine Trainerrolle gewähren erst nach Genehmigung durch eine zweite Person mit `system.manage` Zugriff. Unabhängige Rechte, etwa die Cockpitansicht für Finanzverantwortliche im zugewiesenen Verein, bleiben erhalten. [Prüfung und Umgang mit Altfällen](qa/freigabe-und-wechsel.md).

## 15.12.2026 · Runde 48 · Chat und Verwaltung

In der [Kontenverwaltung](qa/admin-users-r48.md) bleiben Suchbegriff, Reiter und Seite nach dem Bearbeiten erhalten. Bei [Rollenzuweisungen](qa/admin-roles-r48.md) bleiben gesperrte Rollen erkennbar. [Sportarten](qa/admin-sports-r48.md) mit vorhandenen Zuordnungen sind vor dem Löschen geschützt. Der Chat überträgt kompakte Identitätsdaten und hält persönliche Einstellungen anderer Teilnehmer zurück.

## 15.12.2026 · Runde 47 · Kontaktanfragen und Regelkataloge

In der Handelsverwaltung mit `subscriptions.manage` bieten Web und App die Suche nach Name, Betreff und E-Mail sowie den Wechsel des Bearbeitungsstands mit interner Notiz. Das Web lädt den Inhalt beim Öffnen der Ansicht. Bei einer zwischenzeitlichen Änderung schützt eine Versionsprüfung den neueren Stand. Ältere Clients können ohne Versionsangabe speichern. Die vier Handelslisten verwenden eigene Filter und Seiten mit je 20 Einträgen. [Beispiele und Nachweise](qa/runde-47.md).

## 15.12.2026 · Runde 46 · Handelsberichte und Kontoprüfungen

Mit dem Recht `subscriptions.manage` in der mobilen Handelsverwaltung **Berichte und Verwaltung** öffnen. Fünf Menüpunkte führen zu Lager, Anbieterprofil und Standorten, OSS-Bericht, Werbestatistik und Vereinskonten mit getrennten Verkaufspositionen. Die zugehörigen Berichte laden beim Öffnen. [Anleitung und Grenzen](qa/runde-46.md).

## 15.12.2026 · Runde 45 · Neue Konversation und Verwaltung

Unter **Nachrichten → Neue Konversation** nach dem Namen suchen oder blättern. Eine Gruppenauswahl bleibt beim Blättern bestehen. Berechtigte Gruppenverantwortliche können weitere Kontakte einladen. Die Verwaltung durchsucht Verwarnungen einschließlich älterer Einträge nach Suchwort oder Kategorie. Die App bearbeitet Blogkategorien einschließlich Reihenfolge und Aktivstatus. [Bedienung und Grenzen](qa/runde-45.md).

## 15.12.2026 · Runde 44 · Kasse, Dateizugriff und Verwaltung

Die App prüft die komplette Lieferadresse und fragt vor dem Verwerfen nach. Die Webkasse sperrt parallele Änderungen während der Bestellung. Die [Dateiverwaltung](qa/shared-files-r44.md) prüft den Zugang beim Abruf neu. Die [Verwaltung](qa/admin-assignments-r44.md) zeigt Zahlungsstatus, Datum und Notizen in der App. Die [Medienauswahl](qa/media-device-r44.md) bietet bei verweigerter Belegkamera eine Dateialternative.

## 15.12.2026 · Runde 43 · Persönliche Vereinsschlüssel

In **Einstellungen → Sicherheit** und in der **Kontoverwaltung** der App können berechtigte Vereinsverantwortliche [Schlüssel für externe Mitgliederdaten](qa/club-keys-r43.md) verwalten. Jeder Schlüssel hat genau einen Verein, Lese- oder Schreibzugriff und 90 Tage Laufzeit. Für die einmalige Ausgabe ist das aktuelle Passwort erforderlich. Der eigene Widerruf bleibt nach einem Rollenverlust möglich. Das Gründerkonto behält die automatische Rolle `club_owner`. Für die offizielle Verifizierung entscheidet weiterhin ein anderes berechtigtes Konto.

[Empfehlungen](qa/recommendations-app-r43.md), [Verkäuferberichte](qa/admin-market-r43.md) und [Mailwiederholung](qa/mail-retry-r43.md) verwenden in Web und App gemeinsame Entscheidungen am Server.

## 15.12.2026 · Runde 42 · Anmeldung und gemeinsame Daten

Für eine bestehende Adresse zuerst wie gewohnt anmelden und den Anbieter in den Einstellungen verknüpfen. [Anmeldung](qa/social-login-r42.md). Unter [eigene Angebote](qa/product-import-r42.md) wird über alle Seiten geblättert. Der Webimport ist auf 100 Artikel pro Datei begrenzt. Die App zeigt gespeicherte Angebote an. [Eigene Fähigkeiten](qa/profile-recommendations-r42.md) lassen sich in Web und App auch nach dem Ausblenden bearbeiten. [Geplante Nachrichten](qa/chat-scheduled-r42.md) berücksichtigen beim Versand die dann geltenden Rechte.

## 15.12.2026 · Runde 41 · Support, Dateien und Sponsoring

Die [Vereinsauswahl](qa/support-clubs-r41.md) im Support hat eine eigene Seitensteuerung in Web und App. Das [Schutzpostfach](qa/safety-inbox-r41.md) berücksichtigt ausgeschlossene Bearbeiter und zeigt Antworten nur bei tatsächlich möglicher Rückfrage. Auf der [öffentlichen Freigabeseite](qa/web-isolation-r41.md) sind Dokumente lesbar. Das [Sponsorenteam](qa/sponsor-team-r41.md) zeigt den Inhaberwechsel nur mit passender Serverfreigabe. Die App prüft den [Standort](qa/location-device-r41.md) nach Rückkehr und vor Laufbeginn erneut.

## 15.12.2026 · Runde 40 · Posteingang und Geräte

In der Supportbearbeitung sucht ein Wort im Betreff. Mit `#123` lässt sich gezielt nach Ticket 123 suchen, sofern es zum eigenen Postfach gehört. Die App kann Status, Priorität, Kategorie, Verein und Fälligkeit zugleich filtern. Der Zurückweg erhält Auswahl und Seite.

Nach einem Gerätewechsel bleiben frühere Nachrichten im persönlichen Postfach verfügbar. Alte Versandaufträge werden keiner späteren Anmeldung zugewiesen. Die App räumt bei Abmeldung und erneutem Anmelden zuordenbare Systemmitteilungen auf. Eine erneuerte Geräteadresse derselben laufenden Sitzung bleibt erreichbar.

## 15.12.2026 · Runde 39 · Rechte und Anträge

Unter Rollen und Rechte öffnet die App eine vollständige Berechtigungsliste. Im Web lässt sich eine ungespeicherte Änderung beim Wechsel der Rolle behalten. In beiden Oberflächen lassen sich Anträge nach Status und Suchbegriff eingrenzen und die passenden Details aufrufen. Bei der Kontoprüfung laufen offene Prüfungen und Auszahlungspositionen auf getrennten Seiten. [Bedienung und Grenzen](qa/role-catalog-r39.md).

## 15.12.2026 · Runde 38 · Suche und Administration

Eine gespeicherte globale Suche gehört zum eigenen Konto. Treffer können aus mehreren Vereinen mit entsprechender Berechtigung kommen. Beim Kontowechsel schließt die Suche. Alte Eingaben werden verworfen. Bei fehlender Verbindung lässt sich eine private Suche in der App erst nach Wiederherstellung der Verbindung speichern.

Die Rechnungsübersicht zeigt 25 Belege je Seite und die Summen je Währung. Die App sucht die benötigten Personen und Vereine zur Zuordnung bei Bedarf. Im Mailcenter lassen sich sieben Zustellstatus und der Typ kombinieren. Die Aktion zum Erledigen steht nur bei Fehlern und übersprungenen Zustellungen zur Verfügung. Der Status allein stößt keinen Versand an.

## 15.12.2026 · Runde 37 · Ernährung und Datenauskunft

Das Tagebuch, die Tagesübersicht und die Erinnerung teilen die Berechnung des Trinkziels. Der im Konto eingestellte Tag ist maßgeblich. Das Diagramm zählt die sieben Tage bis einschließlich des ausgewählten Tages. Ohne gespeichertes Ziel gilt der bisherige Automatikmodus des Tagebuchs bereits auf dem Dashboard. [Details zu Zeitgrenzen und Berechnung](qa/nutrition-server-r37.md).

Im Web unter Einstellungen → Datenschutz → Datenschutzrechte und in Flutter bei der Datenauskunft gilt „Ernährungstagebuch einbeziehen“ für genau einen Aufruf. Gespeicherte Notizen können persönlich sein. [Umfang der Datei](PRIVACY_RIGHTS_PROCESS.md). Die Redaktion kann [Treffer nach Status und Sprache eingrenzen](qa/admin-editorial-r37.md).

## 15.12.2026 · Runde 36 · Posteingang und Zahlungen

Beim Öffnen einer bestätigten Meldung zeigt Flutter die Detailansicht oder das zugehörige Fachziel. Die Webglocke lädt ihren Zähler neu, wenn die Seite wieder aktiv wird. [Sitzungswechsel und Gelesen-Status](qa/AIRMIUS_MODULVERBUND.md) betreffen getrennte Anmeldungen desselben Kontos ebenso wie einen Wechsel des Nutzers.

Wer Abos verwalten darf, kann in [Web und App](qa/admin-parity-r36.md) offene Überweisungen nach der Referenz suchen und parallel Nutzerabos nach Status eingrenzen.

## 15.12.2026 · Runde 35 · Gemeinsamer Websiteentwurf

Dateien im Entwurf speichern, kontrollieren und bei Bedarf entfernen. Die Verwaltung erhält mit der Einreichung Zugriff und kann im Projektraum antworten. Hat ein zweites Gerät inzwischen Dateien verändert, erscheint der aktuelle Stand zur erneuten Prüfung. [Ablauf im Browser](qa/website-draft-live-r35.md) und [App](qa/website-draft-mobile-r35.md).

## 15.12.2026 · Runde 34 · Teamshop und Rechnungsverwaltung

[Teamsammelbestellungen](qa/bulk-orders-r34.md) erlauben das Blättern durch Aufträge, die Auswahl aus mehreren Seiten und einen sichtbaren Bestellbeginn. Mitglieder erhalten ihre eigenen Positionen. Der Export erfordert Verwaltungsrechte und in Flutter eine Bestätigung vor dem Kopieren. [Manuelle Rechnungen](qa/admin-parity-r34.md) verwenden eine Suche nach genau einem Empfänger. Abo-Rechnungen lassen sich im Web und in Flutter nach Status und Suchbegriff filtern.

## 15.12.2026 · Runde 33 · Auswahl im passenden Kontext

Im Teamchat ab neun Einträgen nach Verein oder Team suchen. Der Feed lädt die verfügbaren Teams bei der Zielgruppenwahl. Die Sammelbestellung lädt nach dem Vereinswechsel die zugehörigen Teams. Bei Zahlungen zuerst Verein und Zahler wählen, dann eine passende Rechnung suchen. Ein Wechsel der Auswahl setzt die Rechnung zurück. Für Sponsoren, Anfragen und Vereine gibt es getrennte Seiten.

## 15.12.2026 · Runde 32 · Von der Meldung zum Ziel

Im Android-Vordergrund öffnet „Öffnen“ das bestätigte Ziel einer ungelesenen Meldung. Die App zeigt vorher einen neutralen Hinweis. Ein erneuter Versuch ist nach vorübergehenden Verbindungsfehlern möglich. Die Teamübersicht kann auch zu Team 51 wechseln. Das Öffnen und Schließen der Details behält die gewählte Seite bei. [Geprüfte Abläufe](qa/session-and-team-followup.md)

Über [eigene Seitennummern und Filter](qa/admin-list-parity.md) sind ältere Websiteanfragen, Bestellungen, Moderationsfälle, Abos und Supportfälle erreichbar. Beim Bestellexport gelten die Filter der Liste.

## 15.12.2026 · Runde 31 · Nachrichten lesen und Listen durchblättern

Im Chat zeigen ein Häkchen den Versand, zwei die Zustellung und die zusätzliche Beschriftung „Gelesen“ den bestätigten Lesestatus an. Die Chatübersicht bezieht die Zahl am Symbol aus der Gesamtzahl der ungelesenen Nachrichten. Die Registerkarte „Ungelesen“ zählt Unterhaltungen. Im Querformat gibt die kompakte Darstellung der Tastatur mehr Platz und erhält den Entwurf beim Drehen.

In der Outfitverwaltung kann man Abos und Lieferungen getrennt in Schritten zu 25 Einträgen durchsuchen. Beim Blättern bleiben die Gesamtzahlen erhalten. Ältere Clients ohne Seitenangabe erhalten weiterhin die bisherige erste Auswahl.

## 15.12.2026 · Runde 30 · Systemdesign und Vereinswechsel

Im Web lässt sich das automatische Design wählen. Die gespeicherte Auswahl bleibt „System“, auch wenn sich die Farben mit dem Gerät ändern. Eine feste Palette bleibt unabhängig davon erhalten. Die App verwendet ihre eigene Gerätepräferenz. Rechnungen zeigen Betrag und Status in der jeweiligen Sprache.

Mitglieder können aus dem öffentlichen Verzeichnis direkt auf ihr Vereinsprofil wechseln. Die bestehende Freigabe entscheidet, welche Inhalte und Aktionen im Ziel verfügbar sind. Die Mitgliedskarte zeigt bei großer Schrift auch das unterscheidende Namensende.

## 15.12.2026 · Runde 29 · Fortsetzen am richtigen Ort

Ein pausierter Lauf lässt sich nach einer Standortprüfung fortsetzen. Die App weist auf ausstehende Positionen hin. Zwischen Punkten mit mindestens 30 Sekunden Abstand beginnt ein neuer Streckenabschnitt, ebenso bei einer bewussten Pause. Der GPX-Export erhält diese Trennung. Bei der Kursfreigabe zählt der Zeitpunkt der eigenen Einschreibung. Nach Erreichen der angezeigten Frist lässt sich die Kursansicht aktualisieren. Benachrichtigungen verweisen auf die konkrete Aufgabe und zeigen bei Bedarf den erforderlichen Vereinswechsel.

## 15.12.2026 · Korrekturen und Bestätigungen

Im Anmeldeformular führt die Eingabetaste von der E-Mail-Adresse zum Passwort und anschließend zur Anmeldung. Die Eventansicht nennt nach der Rückmeldung den bestätigten Status. Bei großer Schrift stehen die vier Antworten untereinander. Die App zeigt für Traineranträge das Ergebnis im Profil. Für die Vereinsprüfung befindet sich die Korrektur der gemeldeten Vereinsnummer im berechtigten Vereinseditor. Ein geänderter Wert wird online zur erneuten Prüfung eingereicht.

In der App öffnet sich die Dateiauswahl für Rechnungen und Gutschriften nach dem autorisierten Abruf eines gültigen PDF. Die Profil- und Anzeigenansichten von Sponsoren wechseln zwischen dem Logo für hellen und dunklen Hintergrund. Fehlt die passende Variante, wird das Hauptlogo verwendet.

## 15.12.2026 · Inventar, Rückmeldungen und Abrechnung

Nach einer abgelehnten Kamerafreigabe im Inventarscanner führt „Einstellungen öffnen“ zu den App-Berechtigungen. Bei Rückkehr startet der Scanner nach Freigabe. Ein gefundener Gegenstand muss separat ausgeliehen werden. Nach einem abgelehnten Code setzt „Weiter“ die Suche fort.

Bei der Auswahl einer Teamfreigabe wird die konkrete Mannschaft geprüft. Persönliche Notizen und Gesundheitsangaben bleiben bei normalen Teamzugriffen geschützt. Antworten zu Partnerschaften führen für geladene Verträge direkt zur Entscheidung. In der Rechnungsverwaltung greifen Suche und Statusfilter über die erste Seite hinaus.

## 15.12.2026 · Runde 26 · Kontoübergreifende Bedienung

Bei einem Gesprächswechsel folgt der persönliche Echtzeitkanal der gewählten Unterhaltung. Nach dem Austritt bleiben weitere Inhalte für das ausgeschiedene Konto gesperrt. Web und App unterscheiden bei Terminen zwischen der Absage durch die Organisation und einer zurückgezogenen eigenen Antwort. Bei einer reinen Änderung der Sporterfahrung bleibt die Sichtbarkeit aus der aktuell gespeicherten Fassung bestehen, sofern die neue App und Serverversion verwendet werden.

## 15.12.2026 · Runde 25 · Rückmeldung und Zusammenwirken

Ein erfolgreicher Einspruch kann einen moderierten Beitrag wieder freigeben, sofern keine unabhängige Entfernung aktiv bleibt. Das Ergebnis ist auch nach einem Wechsel zwischen Web und App sichtbar. Die Profilformulare verwenden dieselben Längengrenzen. Der Widerruf einzelner Einwilligungen lässt andere Freigaben bestehen. Die App verwirft einen offenen Widerrufsdialog beim Wechsel von Konto oder Sitzung. Die [Modulübersicht](qa/AIRMIUS_MODULVERBUND.md) enthält die zugehörigen Prüfungen.

## 15.12.2026 · Runde 24 · Übernahme und Zugriffswechsel

Eine im Web erstellte KI-Vorschau kann in der App geprüft werden. Der Abbruch in der App legt keinen Plan an. Nach ausdrücklicher Übernahme im Web steht der gespeicherte Plan auch in Flutter bereit. Bei Einzelplänen entscheidet die aktuelle Teilnehmerauswahl über Lesen und Protokollieren. Beim Entfernen eines Direktchats behält das Gegenkonto seinen Verlauf. Beim Austritt aus einer Gruppe wird vor dem Löschen des letzten gemeinsamen Verlaufs ausdrücklich gewarnt. Siehe [Chat](qa/module-01.md) und [Training](qa/module-02.md).

## 15.12.2026 · Runde 23 · Vereinsabläufe, App-Abgleich und Wiederholungen

Wer Vereinsmitteilungen bearbeiten darf, kann bei verfügbarer Formulierungshilfe einen Vorschlag für die gewählte Zielgruppe prüfen, verwerfen oder übernehmen. Die Veröffentlichung verlangt eine gesonderte Entscheidung. Bei einem Fehler bleibt die direkte Eingabe möglich.

Nach dem Widerruf einer Elternfreigabe bleiben bestehende Mitgliedschaften erhalten. Weitere Aufnahmen und bestehende Mitgliedskartencodes sind gesperrt. Die App schließt offene geschützte Seiten nach der nächsten erfolgreichen Aktualisierung des Kontos. Eine erneute Freigabe reaktiviert alte Codes nicht.

Der Vertragsstand vom 15.12.2026 für den mobilen Abgleich beschreibt den aktuellen Status und die verfügbaren Abrufwege. Änderungen gehen an den jeweiligen Fachendpunkt. Der Abgleich weist unzulässige Sammelaktionen zurück. Ein gespeicherter Auftrag behält bei erneuter Auslieferung seinen Vorgangsschlüssel. Die [Modulprüfung](qa/module-18.md) beschreibt den geprüften Umfang.

## 14.12.2026 · Runde 22 · Rechnungen, Vereinswechsel, Eingaben und Redaktion

In den Einstellungen führt eine Rechnungsnachricht direkt zur passenden Zeile, auch wenn bereits 30 neuere Rechnungen vorliegen. Rechnungsart und ID verhindern eine Verwechslung mit einem Abo. Ein älterer Treffer gehört dem angemeldeten Empfänger und ändert die Zusammenfassung der letzten 30 Einträge nicht. In Flutter lassen sich Fälligkeit, Teilzahlung und Restbetrag auf der Detailseite aktualisieren. Beim Zurückkehren wird die Liste erneut geladen.

Der Challenge-Editor erhält den eigenen Text, wenn ein anderer Client zwischenzeitlich gespeichert hat. Nach einer verlorenen Bestätigung ergab die Wiederholung weiterhin genau einen Entwurf. Neue und aktuelle Clients übergeben die Bearbeitungsversion. Alte Clients ohne Version können Änderungen weiterhin überschreiben.

Der Fahrtdialog zeigt seine Kernfelder in Deutsch, Englisch, Französisch und Arabisch. Beträge mit Komma, Dezimalpunkt und arabischen Ziffern wurden auf den gespeicherten Centbetrag geprüft.

## 14.12.2026 · Runde 21 · Vereinsfinanzen, Organisation, Abos und Administration

Vereine können im Web Förderanträge führen und Geschäftsjahre vergleichen. Beitragszahlungen, Spenden und Vorauszahlungen werden in Web und App getrennt angezeigt. Die Zuordnung einer Aufgabe zum Sportjahr folgt beim Anlegen dem Fälligkeitsdatum, ersatzweise dem Start. Bestehende Zuordnungen bleiben bei Terminänderungen erhalten.

Abobestellungen berücksichtigen offene Reservierungen bei der Gutscheinobergrenze. Storno oder Fehlschlag gibt die reservierte Nutzung wieder frei. Eine Bestätigung der Zahlung verlängert das betroffene Abo einmalig. Die Fachberichte [Finanzen](qa/module-10.md), [Organisation](qa/module-11.md), [Abos](qa/module-18.md) und [Administration](qa/module-19.md) nennen geprüfte Bedienwege und Grenzen.

## 14.12.2026 · Runde 20 · Konten, Vereinsverwaltung, Finanzen und Marktplatz

**Kassenbuch.** In der Mitgliederverwaltung unter Zahlungen → Kassenbuch → Beleg hochladen können Berechtigte eine PDF- oder Bilddatei auswählen. Datum und Betrag werden, soweit erkennbar, aus dem Dateinamen vorgeschlagen. Vor „Beleg buchen“ lassen sich Werte und Zuordnung ändern. Abbrechen lässt die Datei als unbestätigten Upload bestehen. Eine identische bestätigte Datei zeigt die vorhandene Buchung an.

**SEPA.** Mitgliederverwaltung → Exporte → Lastschriftläufe öffnen → Weitere Rechnungen laden. Das Nachladen verwendet die ID der letzten Rechnung als Seitengrenze. Eine aktuelle Auswahl bleibt bestehen. Ein geändert gewähltes Einzugsdatum entfernt zu spät fällige Rechnungen aus der Auswahl. Der Server prüft beim Vorbereiten die aktuelle Berechtigung und den tatsächlichen Restbetrag erneut.

**Mehrere Konten.** Rollen können für ein Team gelten und werden nach Entzug sofort unwirksam. Für neu gespeicherte Profilbilder gelten die Profilrechte auch beim Öffnen des Links. Beim Verkauf sind die Bestätigungen im Auszahlungsprofil aktiv zu setzen. Für eine Rückgabe wählt der Käufer die betreffende Position und die Menge.

## 14.12.2026 · Runde 19 · Vereinsbeiträge, Sportkarte, Sponsoren und Gastzugang

**Mitgliedschaft.** Im Vereinsprofil bleiben Nummer und aktueller Tarif nach dem letzten möglichen Tarifwechsel sichtbar. Die Aktion zum Erneuern der Mitgliedskarte widerruft ältere Codes des eigenen Kontos im gewählten Verein. Beim automatischen Wechsel gilt die bisherige kurze Übergangszeit.

**Rechnung und Zahlung.** Im manuellen Rechnungsformular lässt sich eine bereits vollständig erhaltene Zahlung mit Zahlungsart, Datum, Referenz und Notiz erfassen. Der Server speichert Rechnung, Buchung und Beleg zusammen. Die Wahl der Zahlungsart löst keinen Bankeinzug aus. Bei einer offenen Rechnung gilt weiterhin der normale Zahlungsablauf. Bei taggenauer Abrechnung zählt der Austrittstag als erster Tag ohne Mitgliedschaft.

**Öffentliche Wege.** Für einfache offene Vereinsanträge und kostenlose öffentliche Kurse bestätigen Gäste mit neuer E-Mail-Adresse einen achtstelligen Code. Erst danach wird der Vorgang angelegt. Bestehende Konten melden sich an. Ein Statuslink zeigt den Bearbeitungsstand, ohne eine Sitzung zu eröffnen. Weitere Voraussetzungen und Grenzen stehen in [Modul 19](qa/module-19.md).

**Partner und Karten.** Projektanhänge verlangen neben der gültigen Adresse ein angemeldetes und weiterhin berechtigtes Konto. Für Routen aus privaten Planentwürfen reicht die Zuordnung zum Team allein nicht aus.

## 14.12.2026 · Runde 18 · Vereinsanträge, Teams, Benachrichtigungen und Lernstudio

Unter **Mitglieder** können Verantwortliche die gefilterte Liste durchblättern, Mitglieder auch auf verschiedenen Seiten auswählen, den neuen Status vorab prüfen und die Ergebnisse pro Person sehen. Die Vorschau lässt sich abbrechen. Haben sich Daten seit der Auswahl geändert, wird der betreffende Status bei einem Konflikt beibehalten. Die übrigen ausgewählten Personen können übernommen werden.

**Qualifikationen** zeigt der Verwaltung die Einträge zur gewählten Person im Verein. In Web und App können dort ein Titel und ein Zeitraum hinterlegt werden. Die vereinfachte Bearbeitung ist auf gewöhnliche, verwaltungsinterne Qualifikationen ohne Nachweispflicht begrenzt. Die übrigen Nachweise werden durch diesen Editor nicht zur Bearbeitung angeboten.

Bei einem beantragten Teamwechsel wird der früheste zulässige Tag kontrolliert. Anschließend ist eine manuelle Freigabe erforderlich. Eine Trainerrolle gilt erst nach Annahme für das jeweilige Team. Der Lernbereich trennt die fachliche Freigabe von der Veröffentlichung des Kurses.

## 14.12.2026 · Runde 17 · Community, Trainer, Vereine und Mitglieder

Vereinsverantwortliche wählen im Cockpit bis zu fünf Schnellaktionen. Die Auswahl ist lokal an Konto und Verein gebunden. „Mitglied hinzufügen“ öffnet mit dem nötigen Recht direkt die Anlage im gewählten Verein. Beim Dateiimport lassen sich im Web Spalten zuordnen und vor der Übernahme erneut prüfen. In Web und App sind weitere Zeilen des Prüfberichts erreichbar. Bestehende Konten bestätigen die Einladung vor der Aufnahme. Den Verlauf und die Qualifikationen übernimmt das System beim Zusammenführen. Interessenten lassen sich seitenweise bearbeiten und archivieren.

Neue Story-Dateien werden über die geschützte Medienroute geladen. Der Zugriff endet mit Ablauf oder Löschen. Die Prüfungen für Trainingspläne berücksichtigen die aktuellen Teamrechte auch bei offenem Editor. Einzelheiten in den Modulberichten [01](qa/module-01.md), [08](qa/module-08.md), [09](qa/module-09.md) und [12](qa/module-12.md).

## 14.12.2026 · Runde 16 · Chat, Training, Vereinskommunikation, Veranstaltungen und Mitfahrten

Unter **Vereine & Teams → Mitteilungen & Umfragen** führt ein eigener Link zur Kommunikation des ausgewählten Vereins. Berechtigte können für Verein oder Team schreiben, als Entwurf speichern, terminieren, veröffentlichen und zurückziehen. Gelesen wird nur für den passenden Empfängerkreis bestätigt. Bei Umfragen kann ein Mitglied seine Stimme ändern. Eine Verwaltungsrolle allein verleiht keine Stimme im fremden Team. Nach der ersten Stimme sind Bearbeitung und Löschung gesperrt. Schließen bleibt für berechtigte Konten möglich.

Bei einem abgebrochenen Chatversand behält der unveränderte Entwurf im offenen Chat die Kennung. Verlassen löscht die Gruppe erst nach dem letzten Austritt. Im Training bleibt der individuelle Entwurfstitel erhalten. Die Verfügbarkeit bleibt bis zur künftigen Änderung aktuell. Nach dem Teamaustritt öffnet ein altes Protokoll keinen Zugang mehr zum Status.

Beim letzten freien Platz entscheidet der gespeicherte Stand bei der Buchung. Im Web ist die Übertragung an eine zulässige Ersatzperson aus der Warteliste möglich. Im Newsletter zeigt der Bestätigungsdialog die Zahl der erreichbaren Adressen ohne gesperrte Personen.

## 14.12.2026 · Runde 15 · Dateien, Ernährung, Kurse und Elternfreigaben

- Beim Hochladen lassen sich private Dateien, Teamdateien und Vereinsdateien unterscheiden. Bei Vereinsdateien wird die gewählte Zielgruppe übermittelt. Ein Freigabelink bleibt auch bei gesperrter Zwischenablage von Hand kopierbar.
- Ein einzelnes metrisch erfasstes Lebensmittel passt seine Nährwerte an die Portion an. Bei fehlender Kamera kann der Barcode eingetippt werden. Bildvorschläge benötigen eine ausdrückliche Bestätigung.
- Kursaufgaben zeigen die vorhandene Fälligkeit in der jeweiligen Sprache. Neue Kursvideos prüfen beim Abruf den aktuellen Zugang. Das lokale Prüfkommando `airmius:audit-media-visibility` zählt Medienreferenzen nach Speicherbereich.
- Der Bestätigungsdialog benennt das Kind. Widerruf und Altersgrenze beenden betroffene Zugriffe. Eine berechtigte zweite Beziehung bleibt erhalten.

## 14.12.2026 · Runde 14 · Feed, Support, Finanzen, Mitfahren und Versand

Über die globale Suche führen Rechnungsnummer oder Titel zur Rechnung. Bei Teilzahlung steht der verbleibende Betrag direkt in der Mitgliederliste. Der Verein kann das Zielkonto im Zahlungsdialog auswählen. Im Shop zeigt jede Position den eigenen Lieferstand und die Sendungsnummer auch dann, wenn kein Tracking-Link vorliegt.

Unter Konto und Hilfe lässt sich eine Anfrage an die Plattform oder einen zugeordneten Verein senden. Bei einer Sicherheitsmeldung muss der zuständige Verein ausgewählt sein. Die vertrauliche Bearbeitung erfolgt in einem separaten Postfach. Bleibt die Bestätigung aus, kann man dieselbe Anfrage im geöffneten Formular erneut senden. Das gilt auch für Antworten. Web und App verwenden dafür pro Vorgang eine einmalige Kennung. Eine Änderung am Inhalt beginnt einen neuen Versuch. Die Kennung bleibt im aktuellen Formular und übersteht keinen Neustart.

Im Feed folgen neue Team- und Vereinsmedien den Zugriffsrechten des Beitrags. Auch vor der Veröffentlichung bleiben hochgeladene App-Bilder privat. Die Upload-API liefert für den Entwurf den Pfad und noch keine veröffentlichte URL.

## 14.12.2026 · Runde 13 · Termine, Wettkampf, Sport-Matching, Mitfahrten und Bewerbungen

Unter **Events → Termin → Abstimmungen** legt die berechtigte Leitung eine Frage mit mindestens zwei verschiedenen Antworten an. Andere berechtigte Konten stimmen ab und können ihre Stimme bis zur Schließung ändern. Nach Absage oder Ablauf bleibt das Ergebnis lesbar. Für eine verpflichtende Absagebegründung zeigt die App ein Eingabefeld beim Absagen. Im Web führt die Liste bei Bedarf zur Detailansicht. Die Anwesenheitsverwaltung bietet berechtigten Personen einen Änderungsverlauf. Der Kalenderexport betrifft jeweils einen Termin. Ein Serienmitglied kann einzeln verschoben werden.

Sport-Matching bietet einen Zeitraumfilter. Bei Fahrten bleibt der genaue Treffpunkt an die Zusage gebunden. Die Wettkampfmeldung lässt sich auf die berechtigte Organisation eingrenzen und beim Öffnen einer Meldung gezielt anzeigen. Beim Bearbeiten einer Bewerbung wird ein zwischenzeitlicher Statuswechsel berücksichtigt.

## 14.12.2026 · Runde 12 · Vereinskalender, Wettkampf, Recruiting und Mitfahrten

Im Vereinscockpit führt „Kalender öffnen“ zum Kalender des gewählten Vereins. Tag, Woche, Monat und Jahr lassen sich direkt umschalten. Eine Monatsüberschrift im Jahresraster öffnet den Monat, eine Datumsüberschrift die Tagesansicht. „Heute“ wechselt zum aktuellen Datum. „Neue Aufgabe“ übernimmt den gewählten Kalendertag. Der Zugriff auf bestehende Aufgaben folgt den Bearbeitungsrechten. Bei Veranstaltungen zeigt der Dialog Zeit und Ort und führt zu den Details. Web und Flutter rechnen einen Termin bis einschließlich seines letzten belegten Tages. Ein Ende genau um Mitternacht belegt keinen weiteren Tag.

In den Aufstellungen sind lesende und bearbeitende Rollen getrennt. Bei Bewerbungen prüfen Empfängerauswahl und Statusänderung die Zuständigkeit für den konkreten Verein. In den Mitfahrten bestimmen aktuelle Vereins-, Team- und Familienrechte den Zugriff auf geschützte Angebote. Eine frühere Zusage allein gewährt keine fortlaufende Einsicht.

## 14.12.2026 · Runde 11 · Fehlende Bestätigungen und Vereinsrechte

**Erneut senden** · Fehlt bei der Neuanlage einer Challenge oder Vereinsaufgabe oder beim zugehörigen Kommentar die Bestätigung, dieselbe Eingabe im offenen Formular erneut senden. Der Server prüft Konto, Ziel, Anfrageinhalt und aktuelle Rechte. Eine bereits gespeicherte Aktion liefert den aktuellen Stand. Bei einer zwischenzeitlichen Löschung oder Sperre gibt es keinen Zugriff auf die alte Antwort. Nach einer Bestätigung ist eine weitere identische Eingabe ein neuer Vorgang.

**Gültigkeit** · Web und App halten die Kennung nur im Speicher des jeweiligen Formulars. Der Server versieht die Bestätigung mit einer Frist von einem Tag. Nach einem Neustart, Verlassen des Formulars oder einem vollständigen Neuladen zuerst den aktuellen Stand der Liste prüfen. Eine geänderte Nutzlast ist ein neuer Vorgang. Dateianhänge haben einen eigenen Übertragungsweg. Schlägt das Anhängen nach erfolgreicher Anlage fehl, bleibt die Aufgabe bestehen.

**Technik** · [Server](../app/Support/Api/V1/IdempotentCreation.php) · [Web](../resources/js/utils/pendingSubmission.js) · [Flutter](../mobile/airmius_mobile/lib/core/pending_submission.dart) · [Nachweise](TEST_RESULTS.md).

## 14.12.2026 · Runde 10 · Challenges und Auszeichnungen

Die Challenge zählt je Person und Datum den zuletzt gespeicherten Wert. Ein Wochenziel beginnt auch in einer angebrochenen ersten Woche, der nächste Abschnitt beginnt am Montag. Nach Ende oder bestätigter Absage sind weitere Einträge gesperrt. Abgesagte Challenges behalten ihren Auswertungszeitraum. Offene und abgelehnte Einladungen sehen nur die zuständige Bearbeitung und die jeweils eingeladene Person. Die Diskussion zeigt bis zu 200 aktuelle Kommentare in zeitlicher Folge.

Unter „Meine Badges“ steht der Vergabegrund in der Sprache des Betrachters. „XP bei Vergabe“ beschreibt den damaligen Kontostand. Die App lädt weitere Auszeichnungen auf Wunsch nach und behält geladene Einträge bei einem Fehler. Ein erneuter Versuch führt identische Einträge zusammen.

## 14.12.2026 · Runde 9 · Vereinsaufgaben in Web und App

Die Aufgabenerfassung im Web führt durch Grunddaten, Planung sowie Checkliste und Dateien. Zwischen den Schritten bleiben Eingaben erhalten. Nur Bearbeitungsberechtigte dürfen Checklisten verändern. Der persönliche Fortschritt wird getrennt von den Änderungen anderer Beteiligter gespeichert. Eine eigene Aufgabe zu erledigen hat keine Auswirkung auf offene Rechnungen oder Anträge.

Web und Flutter übergeben beim Bearbeiten und Löschen eine Version der Aufgabenfelder. Kommentare und Anhänge sind davon unabhängig. Bei einer zwischenzeitlichen Änderung bleibt der Entwurf zum Vergleich erhalten. Beim Entzug der Berechtigung wird der Zugriff gesperrt. Der Kalender verwendet die jeweilige Frist samt Uhrzeit. Wird das Datum gelöscht, entfällt auch die Uhrzeit.

## 14.12.2026 · Runde 8 · Navigation und Vereinsaufgaben

Die App erhält ungespeicherte Eingaben bei einem fehlgeschlagenen Speicherversuch. Sie fragt vor dem Verwerfen nach und unterscheidet eine gespeicherte Aufgabe mit fehlendem Anhang von einem fehlgeschlagenen Speichervorgang. Bei einem Vereinswechsel fragt das Web vor dem Verwerfen nach. Eine Datei lässt sich an derselben Aufgabe erneut hochladen. Erledigte Aufgaben zeigen Kommentare und Anhänge auf Wunsch an. Im Webkalender steht der Status neben dem Datum.

Dateivorschauen richten sich nach Aufgabe und aktiver Mitgliedschaft. Nur der Ersteller darf einen Anhang entfernen. Die neue Migration markiert noch verknüpfte Standardanhänge in der Datenbank als aufgabengebunden. Eine entfernte Verknüpfung gibt die Datei nicht für den allgemeinen Dateibereich frei. Der Speicherinhalt wird beim Abhängen nicht automatisch gelöscht. Bereits früher abgetrennte Dateien ohne eindeutige Zuordnung bleiben zur Prüfung offen.

## 14.12.2026 · Runde 7 · Web und Flutter

Über die Vereinsauswahl wechseln Mitgliederlisten, Aufgaben und Kalender gemeinsam. Nicht gespeicherte Eingaben vor dem Wechsel sichern. Ein Stift neben einer gespeicherten Ansicht ändert ihren Namen. Die Änderung gilt auch nach dem erneuten Laden auf dem anderen Gerät. Mitglieder- und Rechnungsfilter mit Vereinsbezug gehören zum jeweiligen Verein. Die globale Suche bleibt kontoweit. Berechtigte Nutzer können einen Rechnungsbeleg direkt öffnen.

## Lokale Nachprüfung vom 14.12.2026 · Runde 6

Kontoeinstellungen lassen sich getrennt für Datenschutz, Benachrichtigungen, Eventvorgaben, Adresse, Design und Navigation speichern. Beim Wechsel zwischen App und Web bleiben unberührte Werte erhalten. Die App speichert bestätigte Benachrichtigungseinstellungen pro Konto und aktualisiert das Fußmenü nach erneutem Abruf des Kontos. Die mobile Seitenleiste unterstützt Escape und Fokus-Rückgabe.

## Lernraum und bezahlter Zugang · 14.12.2026

Notizen sind persönlich. Kursfragen und Antworten sind für den zugelassenen Teilnehmerkreis einsehbar. Bei Aufgaben bleiben Antworttext und Link zum Überarbeiten erhalten, falls gespeichert. Die Bewertung bezieht sich auf die zum Zeitpunkt der Abgabe gültigen Punkte. Eine Bewertung mit null Punkten ist von einer fehlenden Bewertung unterscheidbar.

Das Ausblenden eines Kurses ändert nur die persönliche Liste. Beim zulässigen Wiedereinstieg bleibt die bestehende Einschreibung mit dem Fortschritt erhalten. Bei mehreren abgeschlossenen Käufen desselben Kurses bleibt der Zugriff bestehen, solange ein gültiger Kauf des Kontos verbleibt.

## 14.12.2026 – Gemeinsamer Stand von Web und App

- Der Trainingszeitpunkt wird für die Übertragung in UTC umgerechnet und zur Anzeige in die Ortszeit zurückgerechnet. Im Web bleibt eine Erklärung für einen abgelehnten Teamaustritt im geöffneten Dialog lesbar.

- Im Profil unter **Sportarten** lässt sich ein Eintrag direkt bearbeiten. Das Formular lädt Einordnung, Erfahrung und Sichtbarkeit. Für neue Einträge steht die Webauswahl auf „Nur ich“. Bei einem bestehenden Eintrag verändert eine reine Niveauänderung die Sichtbarkeit nicht. Öffentliche Suche und die zugehörigen Skills beachten die Sportfreigabe.
- Chatlistenzähler unterscheiden Unterhaltungen pro Filter und ungelesene Nachrichten. Die älteren App-Anfragen bleiben verwendbar. Challenges können je Bereich in Seiten geladen werden, unabhängig von der Anzahl öffentlicher Einträge.
- Eine Aufnahme ins Team erhält die bestehende Vereinsrolle und das Eintrittsdatum. Ein laufendes Ausschlussverfahren oder ein Widerspruch verhindert die erneute Aufnahme. Beim eigenen Teamaustritt prüft der Verein auch offene und überfällige Mitgliedsrechnungen.
- Rückmeldungen zum Zurücksetzen des Passworts liegen auf Deutsch, Englisch, Französisch und Arabisch vor.

## 14.12.2026 – Übergänge im Tagesablauf

Ein erneuter Versuch im geöffneten Trinkformular zählt nur einmal, wenn Menge, Tag, Getränk und Vorgangskennung gleich bleiben. Die Kennung bleibt bis zur Bestätigung im Arbeitsspeicher. Ein weiteres Glas nach einer erfolgreichen Antwort bekommt eine neue Kennung. Die Zuordnung gilt pro Konto und benötigt dieselbe additive Migration wie Mahlzeiten.

Die Buchung einer Vereinszahlung prüft unter der Rechnungssperre, ob ein vorhandener Schlüssel zur selben Buchung gehört. Die Prüfung verwendet für die vollständige Zahlung den ursprünglichen Buchungsbeleg. Bei derselben Bestätigung werden weder ein weiterer Beleg noch eine zweite Benachrichtigung erzeugt. Eine Teilzahlung braucht einen Betrag. Ein neuer Vorgang für eine bereits bezahlte Rechnung wird wie bisher abgelehnt.

In der Terminliste zählt ein über Nacht laufender Termin zum aktuellen Kalendertag, falls er nach Mitternacht endet. Endet er genau um Mitternacht, gehört er zum Vortag. Der Filter für Vergangenes berücksichtigt weiterhin ganztägig den Starttag eines Termins ohne Endzeit. Die nächste Veranstaltung und die Zahl der noch bevorstehenden Starts beziehen sich weiterhin auf die tatsächliche Uhrzeit.

## 14.12.2026 – Gemeinsamer Stand für Web und Flutter

Beim erneuten Senden einer Mahlzeit verwenden die Clients für denselben unbestätigten Vorgang dieselbe Kennung. Der Server vergleicht den ursprünglichen Inhalt pro Konto und schützt bereits bearbeitete oder gelöschte Datensätze. Zwei absichtlich getrennte Einträge dürfen identisch sein. Vor dem Einsatz ist die Migration `2026_12_14_030001_add_submission_to_nutrition_meals.php` erforderlich.

Die Mitgliedskarte wird beim Zurückkehren erneut geprüft. Bei einem Vereinswechsel blendet die App die bisherigen Mitgliederdaten aus, setzt die bisherige Auswahl zurück und verwirft veraltete Ladeantworten. Beim Anlegen mit anschließender Zahlung darf die Rechnung nur mit der ursprünglichen Sitzung und dem gewählten Verein weiterbearbeitet werden.

Der Familienkalender kann eigene Helferschichten anzeigen. Der Warenkorb fordert bei geänderten Preisen eine erneute Bestätigung an. Für die Verwaltung der Abos und der Outfit-Abos gelten getrennte Zugriffsrechte, die das Webmenü jetzt einzeln auswertet. Weitere Änderungen und Testgrenzen stehen im [Modulüberblick](qa/AIRMIUS_MODULVERBUND.md).

## 14.12.2026 – Modulübergreifende Suche

Die globale Suche liefert im Web und für Flutter mit `module_links=2` zusätzlich Mitfahrten, Familienkalender, Benachrichtigungen, Übungsbibliothek, Trainingsverfügbarkeit und Abos. Ältere Clients erhalten die bisherigen 28 Ziele mit unveränderten IDs. Die Mitfahrten-Suche verwendet dieselbe `viewAny`-Prüfung wie der Zieleinstieg. Die [Modulübersicht für Web und App](qa/AIRMIUS_MODULVERBUND.md) ordnet 490 bestehende Web-Prüffälle 19 Hauptbereichen zu und nennt die jeweiligen Einstiege im Code.

## 13.12.2026 – Airmius Gym Mode

Unter Mein Sport → Training öffnet Airmius Gym Mode ein freies Training. Im Web gibt es zusätzliche Einstiege bei strukturierten Übungen und Kraft-Einheiten, in Flutter über die Startaktion der Planeinheit. Aus den letzten 30 sichtbaren Logs werden nur eigene, absolvierte Kraftsätze für Wiederholung und Vergleich genutzt. Der Wechsel über die Übungsauswahl behält alle offenen Sätze. Ersetzen tauscht nur die offenen Sätze aus. Maximal 40 Sätze pro Protokoll. Das Volumen zählt abgeschlossene Wiederholungen mal Gewicht. Pausen beziehen sich auf einen absoluten Endzeitpunkt.

Freie Einheiten werden privat gespeichert. Die Flutter-Startaktion eines Plans behält die bisherige Trainerfreigabe. Die Web-Vorschau speichert beim Abschluss privat. Entwürfe sind kontogebunden. Im Web bleibt der Entwurf im gleichen Tab für bis zu 24 Stunden ab Start wiederherstellbar. Flutter nutzt den lokalen Entwurf pro Planeinheit, freie Einheiten belegen Platz 0. Die Aufbewahrung beträgt dort 24 Stunden ab letzter Speicherung. Nach unklarer Übertragung werden Schlüssel und Inhalt für den erneuten Versuch beibehalten. Der Versuch läuft bei geöffnetem Trainingsbildschirm oder nach Wiederaufnahme. Die API weist einen abweichenden Kontoinhaber zurück.

## 13.12.2026 – Trainer-Cockpit T15-02

Das Trainer-Cockpit unter /trainer-cockpit und in Flutter bietet Team-, Teamsport- und Personenfilter, Datumswahl für Montag bis Sonntag und eine Auswertung für 7, 30 oder 365 Tage mit Vorzeitraum. Balken zeigen Minuten je Woche mit Aktivität. Datumstexte in Web und App erscheinen numerisch als `dd.MM.yyyy`; Zeitstempel behalten zusätzlich ihre Uhrzeit. Das native Web-Datumsfeld bleibt browser- und betriebssystemgesteuert. Persönliche Historie bis 30 Einheiten. Die separate Planauswertung behält eigene Filter.

### Tutor-Studio im Web (13.12.2026)

„Neuen Kurs erstellen“ öffnet `/learning/studio/create` mit eigener Berechtigungsprüfung. Der erste Schritt speichert die Grundangaben bei verfügbarem `sessionStorage` pro Benutzer im Tab zwischen. Nach 24 Stunden werden sie beim nächsten Aufruf verworfen, ebenso bei Abbruch über „Zurück“ oder erfolgreicher Anlage. Erst „Entwurf speichern und weiter“ legt den privaten Kurs serverseitig an. Anschließend führen Inhalte, Einstellungen und Prüfung durch den Editor. In Entwürfen liegt die Statusauswahl im letzten Schritt. Die Vorschau zeigt einen Auszug der Kursdaten. Lektionen lassen sich innerhalb eines Kapitels ziehen oder mit den Verschiebeschaltflächen sortieren.

Duplizieren setzt Eigentum und Erstellerrecht voraus, bei Vereinskursen zusätzlich die Änderungsberechtigung am selben Verein. Die Kopie hat eine eigene Übersetzungsgruppe und übernimmt Inhalte samt Medienverweisen, jedoch keine Teilnahmen, Abgaben, Freigaben, Termine oder Gutscheine.

Ohne Kurs- oder Bearbeitungsparameter zeigt `/learning/studio` die Kursübersicht. Suche und Status filtern lokal innerhalb der gewählten Sprache. Im Editor wechseln sieben Bereiche über vertikale Tabs oder auf schmalen Flächen über ein Auswahlfeld. Die Checkliste zeigt den gespeicherten Stand. Beim Neuladen und bei Inertia-GET-Navigation warnt das Studio vor offenen Formularänderungen. Speichern bleibt manuell.

### Web-Lernraum (13.12.2026)

`LearningCourseShow.vue` zeigt die öffentliche Beschreibung vor der Einschreibung und bei Kurszugriff einen Lernbereich mit Fortschritt, Kursplan und Lektionsnavigation. Ab 1024 px steht der Plan neben dem Inhalt. „Zum Lernraum“ springt zur nächsten verfügbaren unerledigten Lektion. Der Wechsel über die Navigation schließt keine Lektion ab. Pflichtstatus und Rückmeldung stehen an der Aufgabe. Entwürfe der Aufgaben sind an ID, Revision und Abgabezeit gebunden und gehen beim Neuladen verloren. Es gibt keine zusätzliche serverseitige Speicherung.

Ergänzungen aus der [Webabnahme vom 12. Dezember 2026](qa/AIRMIUS_WEB_ABNAHME.md). Bei fehlenden veröffentlichten Mitgliedschaftstypen ist die allgemeine Online-Vereinsanfrage verfügbar. Im Trainer-Cockpit berücksichtigt die Warteliste den letzten Beitrag im Feedbackverlauf. Moderationsentscheidungen eröffnen dem betroffenen Autor im Web den vorgesehenen Einspruch. Vereinsverantwortliche mit Bearbeitungsrecht können in der Mitgliederverwaltung den Familienzugriff für ein zugeordnetes Kind entziehen.

Stand: 12. Dezember 2026. Die Übersicht ordnet die im Repository belegten Fachbereiche ein. Verfügbarkeit hängt unter anderem von Konto, Rolle, Sichtbarkeit, Tarif und aktivierten Integrationen ab. Den Laufzeitnachweis führt [TEST_RESULTS.md](TEST_RESULTS.md). Für einzelne Aktionen und Routen weiter im [Funktionsindex](FUNCTIONS_INDEX.md) oder direkt im aktuellen Routencode suchen.

| Bereich | Abläufe und fachliche Entscheidungen | Einstieg für Folgearbeit |
| --- | --- | --- |
| Gast, Konto und Datenschutz | Öffentliche Inhalte wie Vereine, Blog, Preise, Marktplatz und Kurse. Registrierung, Verifizierung, Anmeldung, 2FA, Profilvervollständigung, Kontoeinstellungen und Datenschutzanfragen laufen über eigene Pfade. Erziehungsberechtigte verknüpfen Kinder und bearbeiten Einwilligungen. | [Gast-Routen](../routes/guest.php), [Fortify](../app/Providers/FortifyServiceProvider.php), [Guardian](../app/Services/GuardianChildRelationshipService.php), [Datenschutzrechte](PRIVACY_RIGHTS_PROCESS.md) |
| Community, Chat und Dateien | Feed, Stories, Reaktionen, Freundschaften, Chats, Anfragen, Anhänge, Dokumente, Freigaben und Benachrichtigungen. Nachrichten und Downloads richten sich nach Mitgliedschaft, Freigabe und Sichtbarkeit. Gruppenbeitritt und Austritt beeinflussen den Zugriff auf Chatverläufe. | [ChatService](../app/Services/ChatService.php), [Datei-Policy](../app/Policies/FilePolicy.php), [Kommunikationsvertrag](COMMUNICATION_T037C_CONTRACT.md) |
| Vereinsorganisation | Vereine, Abteilungen, Mannschaften, Mitgliederanträge, externe Mitglieder, Stammdaten, Mitgliedsausweise, Rollen und Vertretungen. Aufgaben, Inventar, Personalplanung, Newsletter, Umfragen und Gremien liegen im Vereinskontext. Der Mitgliedschaftsstatus hat Auswirkungen auf Rechte und Folgeprozesse. | [Club-Cockpit](../resources/js/Pages/Auth/Dashboard/ClubCockpit), [Mitgliedschafts-Lebenszyklus](../app/Services/ClubMembershipLifecycleService.php), [Vereinsstruktur](CLUB_ORGANIZATION_STRUCTURE.md), [Gremien](CLUB_GOVERNANCE_STRUCTURE.md), [Satzungen und Ordnungen](CLUB_POLICY_DOCUMENTS.md) |
| Vereinsfinanzen | Beitragsregeln, Rechnungsläufe, Mahnwesen, Bankimporte und Zahlzuordnung, SEPA-Läufe mit Freigabe und Export, Rückläufer und Gebühren, Perioden und Jahresabschluss. Im Prüfpfad Aktionsrechte, Freigabestatus, Beträge, Wiederholungen und Abschlussgrenzen berücksichtigen. | [Beitragslauf](../app/Services/ClubContributionInvoiceRunService.php), [SEPA](../app/Services/ClubMembershipSepaService.php), [Jahresabschluss](../app/Services/ClubFinanceYearCloseService.php), [SEPA-Rückläufer](CLUB_SEPA_RETURN_IMPORT.md) |
| Teams, Termine und Planung | Teambeitritte, Einladungen und Wechsel, Kader, Anwesenheit, Kalender, Terminserien, Zu- und Absagen, Check-in und Wettkampfplanung. Termine haben öffentliche, vereinsbezogene, teambezogene oder persönliche Sichtbarkeit. | [Team-Policy](../app/Policies/TeamPolicy.php), [Event-Modell](../app/Models/Event.php), [EventService](../app/Services/EventService.php), [Planungs-API](../routes/planning-api.php) |
| Training, Fortschritt und Ernährung | Trainer-Cockpit, Übungsbibliothek, Trainingspläne und Einheiten, Zuweisung und Übergabe, Trainingsprotokoll und Feedback, Trainings-KI im Hintergrund. Persönliche Fortschritts-, Gamification- und Ernährungsansichten folgen eigenen Zugriffs- und Tarifregeln. | [Trainings-Services](../app/Services/Training), [Praxisprüfung Datenschutz](TRAINING_PRIVACY_AUDIT_T025A.md), [Gamification](../app/Services/GamificationService.php), [Ernährung](../app/Http/Controllers/NutritionController.php) |
| SportMatching, Sportkarte und Mobilität | Angebote, Bewerbungen und Teilnahme im SportMatching. Eigene Angebote können im Web bearbeitet und gelöscht werden. Karte für Orte, Routen und Tracks mit Routing und GPX. Mitfahrten mit Anfragen und Preisvereinbarungen. Bei Preiswechsel bleibt die alte Vereinbarung gespeichert, bis der Mitfahrer die neue Fassung bestätigt. | [SportMatching](../app/Http/Controllers/SportMatchingController.php), [GPX](../app/Services/SportMapGpxService.php), [Routenmetriken](../app/Services/SportRouteMetricService.php), [Mitfahrpreise](RIDE_PRICING_2026-11-18.md) |
| E-Learning | Kurskatalog, Tutor-Studio, Buchung und Einschreibung, Lektionen, Fortschritt, Quiz und Aufgaben, Zertifikate. Ausblenden setzt die Sichtbarkeit im eigenen Bereich zurücknehmbar. Verlassen sperrt Lernzugriff und bewahrt Fortschritt und Kaufbelege. Erneute Teilnahme kann dieselbe Einschreibung reaktivieren. | [Studio](../app/Http/Controllers/LearningStudioController.php), [Lern-Services](../app/Services/Learning), [Teilnahme](LEARNING_PARTICIPATION_2026-11-19.md), [Assessments](LEARNING_ASSESSMENTS_2026-11-19.md), [Kurs-Discovery](LEARNING_DISCOVERY_2026-11-19.md) |
| Marktplatz, Commerce und Abos | Anbieterbewerbungen, Produkte, Bestand, Warenkorb, Bestellungen, Versand, Rückgaben/Erstattungen und Anbieter-Auszahlungen. Daneben Konto- und Vereinsabos, Add-ons und Outfit-Abos. Entitlements, Kaufstatus, Zahlung und Providerbestätigung separat prüfen. | [Commerce-API](../app/Http/Controllers/Api/V1/CommerceController.php), [Bestand](../app/Services/CommerceInventoryReservationService.php), [Erstattungen](../app/Services/CommerceRefundService.php), [Abo-Services](../app/Services/Subscriptions), [Logistik](marketplace-logistics.md) |
| Partner, Recruiting und Agentur | Sponsorprofile, Partnerschaften, Kampagnen und Leistungen, sportbezogenes Recruiting mit öffentlichen und vereinsinternen Stellen sowie Agentur-Briefings und Website-Projektzusammenarbeit. Jeder tatsächliche Statuswechsel einer Bewerbung benachrichtigt verknüpfte Bewerberkonten in Web und App; Angebote und Zusagen behalten ihre spezifischen Hinweise. | [Sponsor-Arbeitsbereich](../app/Services/SponsorWorkspaceService.php), [Recruiting](../app/Services/RecruitingPipelineService.php), [Projektzugriff](../app/Services/WebsiteProjectAccess.php) |
| Administration und Betrieb | Nutzer- und Rollenverwaltung, Supporttickets, Content-Moderation, Plattforminhalte, Betriebsansichten sowie geplante Work-Automation. Zugriff und Audit richten sich nach Aktion und Arbeitsbereich. | [Admin-Routen](../routes/admin.php), [Support-API](../app/Http/Controllers/Api/V1/SupportTicketController.php), [DSA-Prozess](DSA_MODERATION_PROCESS.md), [Work-Automation](../app/Services/WorkAutomationJobService.php) |

## Änderungsfolgen mitprüfen

- **Mitgliedschaft und Rollen:** Einladung, Aufnahme, Austritt, Sichtbarkeit, Delegation, Listen/Exporte und Benachrichtigungen an die tatsächlichen Fachgrenzen koppeln. [Vereinsdelegationen](CLUB_PERMISSION_DELEGATIONS.md).
- **Termine und Routen:** Listenansicht, Kalender, Detailansicht, Teilnehmerstatus, Erinnerung, Export und Besitzbezug abgleichen. Beim Lesen älterer Fachverträge die [dokumentierten Abweichungen](KNOWN_BUGS.md) berücksichtigen.
- **Kauf, Abo und Kurs:** Gast- und Konto-Checkout, Bestandsreservierung, Idempotenz, Webhook und Rechnung prüfen. Je nach Produkt auch Kurszugriff, Erstattung und Entitlement-Widerruf abdecken. [Testplan](TEST_PLAN.md).
- **Medien und Kommunikation:** Gemeinsame Änderungen in Web und API/App verfolgen. Upload, Vorschau, Download, Deep Link, Zustellung und Rechteentzug separat prüfen. [Kommunikationsvertrag](COMMUNICATION_T037C_CONTRACT.md), [Push-Runbook](PUSH_NOTIFICATIONS_RUNBOOK.md).
