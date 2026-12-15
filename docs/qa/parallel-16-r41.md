# Alle 16 teilbelegten Fachfälle · Runde 41

15.12.2026 · [Prüfmatrix mit 490 Fällen](airmius-web-pruefmatrix.csv) · [Einzelabnahme](AIRMIUS_WEB_ABNAHME.md)

Vier Arbeitsbäume mit getrennten lokalen Testdaten wurden eingesetzt. Für alle 16 Fälle gibt es einen aktuellen Nachweis. Die Spalte rechts zeigt, weshalb eine Prüfung eines konkreten Ablaufs noch keine Abnahme des ganzen Falls erlaubt. Die 473 bereits bestandenen Fälle gehören zum kumulierten Stand. Die externe Anmeldung T01-14 ist ein weiterer, separat blockierter Fall. Sie erfordert eine freigegebene Testanbindung mit Anbieterzustimmung und Abbruch.

## Ergebnisse je Fall

| Fall | Worktree | Neuer Nachweis | Was für die vollständige Abnahme fehlt |
| --- | --- | --- | --- |
| T02-12 · API-Zugang | Konten | In 13 Tarifen keine Schlüsselausgabe per Web. Getrennte Lese- und Schreibzugänge für Mitgliederaustausch geprüft. Der widerrufene Zugang schlägt fehl, Leserechte bleiben erhalten. | Klären, ob der deaktivierte Selbstbedienungsweg entfällt. Der Test erzeugt eingeschränkte Schlüssel in der Testumgebung. |
| T06-05 · Appzustände | Geräte | Mit zwei angemeldeten Flutter-Sitzungen am selben Server das Öffnen des Benachrichtigungsziels geprüft. [Android-Startzustände](push-device-r40.md) zuvor lokal simuliert. | Tatsächliche Zustellung und Öffnung bei aktiver, im Hintergrund befindlicher oder geschlossener App über FCM und APNs. |
| T06-10 · Kontowechsel | Geräte | Sitzung gewechselt und verspätete Ereignisse aus der vorigen Sitzung verworfen. Serverseitige Zuordnung und Ablauf einbezogen. | Wechsel auf physischen Geräten mit tatsächlich unterwegs befindlichen Meldungen. |
| T06-11 · Wiederholung | Geräte | Wiederholtes Öffnen und Änderung des Lesestatus während ein zweiter Client das Detail offen hält. | Push-Wiederholung und Lesestatus auf zwei realen Geräten. |
| T15-01 · Trainerrolle | Konten | Die allgemeine Trainerrolle gilt sofort. Ablehnung entfernt die vorläufige Rolle. Eine eigene Genehmigung ist gesperrt. | Festlegen, ob die Rolle erst nach Genehmigung gelten soll. Aktuelle Regel weicht von der Checkliste ab. |
| T17-01 · Erster Verein | Konten | Die Registrierung verknüpft den Besitzer mit dem richtigen Verein und vergibt `club_owner`. Die Prüfung des Vereins bleibt offen. Kein offizieller Status, kein Recht zur Systemverwaltung. | Klären, ob bei Erstanlage ausschließlich der Vereinsbezug gelten soll. |
| T33-21 · Verwaltungslisten | Zentrale | [Vereinsauswahl im Support](support-clubs-r41.md) über sechs Seiten mit bis zu 142 Vereinen, zweiter Ticketseite und Rechteentzug. Zusätzlich Suche und zweite Seite im [Schutzpostfach](safety-inbox-r41.md). | Listen, Filter, Aktionen und Exporte über alle übrigen Verwaltungsbereiche vergleichen. |
| T34-05 · Arbeitsbereichcache | Web | [Private Rechnungen und Dateien](web-isolation-r41.md) beim Wechsel, Offline-Verlauf, zweitem Tab, Suche und gesperrtem Speicher in Edge mit 320 und 768 Pixeln geprüft. | Weitere Browser, App-Speicher und Arbeitsbereiche. |
| T34-10 · Sitzungsdaten | Web | Private Vorschau und Download beim Konto des Besitzers erreichbar, beim zweiten Konto HTTP 403. Gastvorschau von Textdateien und PDF auf der eigenen Freigabeseite wieder lesbar. PDF-Download bytegleich. Widerruf 404 und Ablauf 410. | Externe Verbindungen, Protokolle und übrige Ausgaben. |
| T35-01 · Eingabegrenzen | Zentrale | [Schutzmeldung und Rückfrage](safety-inbox-r41.md) mit Minimum, Maximum, Überlänge und anschließend korrigierter Eingabe. | Grenzfälle der übrigen Formulare in allen unterstützten Sprachen. |
| T35-02 · Zeichen | Zentrale | Emoji am Ende eines 160 Zeichen langen Betreffs wird über Web, Flutter und Laravel einheitlich gezählt. Lange Texte beim Wiederöffnen geprüft. | Übrige Ansichten und Exporte. Das Schutzpostfach bietet keinen Export. |
| T35-04 · Kleine Displays | Zentrale | [Support](support-clubs-r41.md) bei 320 × 640 und 640 × 320 mit Drehung. Tastatur in Flutter simuliert. Dialogüberlauf korrigiert. | Weitere Seiten, echte Tastaturen und Geräte mit abweichenden Bildschirmgrößen. |
| T35-12 · Abbruch | Zentrale | Abbruch einer App-Notiz, Rückkehr zur richtigen Ticketseite und Abbruch einer [Rollenänderung](sponsor-team-r41.md) im Web. Keine ungewollte Änderung. | Systemnavigation und Abbrüche in weiteren Formularen. |
| T35-15 · Gerätezugriff | Zentrale | [Android 16 im Emulator](location-device-r41.md) mit ungenauer Freigabe, Abschaltung, Widerruf, wieder geöffnetem Entwurf und manueller Alternative. | Echte Geräte einschließlich iOS. Der sofortige Serverzustand nach Prozessende ist nicht belegt. |
| T36-02 · Oberflächen | Web und Zentrale | [Inventar](ui-coverage-followup.md) von 596 Vue- und 450 Flutter-Dateien. Alle 140 aktiven Seiten in Webantworten zugeordnet. Zusätzliche Bedienwege in Support und Sponsoring. | Alle Komponenten, Rollen, Tasten, Navigation und dauerhaften Änderungen einzeln belegen. |
| T36-11 · Leistung | Geräte und Zentrale | 30 Webaktionen und 33 Flutter-Listenabrufe mit 136 bis 142 Vereinen. Größte Antwort 33.988 Byte. 500 simulierte Push-Zustellungen mit einer Freigabe und 5.001 Datenbankabfragen. | Vereinbarte Antwortzeit- und Größenziele unter repräsentativer Last. Der lokale Versand nutzte einen Testtransport. |

## Trennung und Wiederholung

Die drei zusätzlichen Checkouts unter `C:/Users/pcc/.codex/worktrees` wurden mit dem bisherigen Stand der Runde 40 auf Basis von `c7b9165e` eingerichtet. Jeder PHP-Testlauf nutzte eigene temporäre Daten, SQLite und Testkonten. Der korrigierte Stand liegt zentral in `chat-upload-hotfix/airmius`. Die drei weiteren Arbeitsbäume sind Prüfkopien. Ihre Änderungen sollen nicht zusätzlich zusammengeführt werden.

- **r41-konten/airmius** · 56 PHP-Tests mit 803 Zusicherungen plus 13 Tarifproben mit 57 Zusicherungen. Serverklassen `ExternalApiContractTest`, `PushSessionLifecycleTest`, `RoleApplicationTest`, `ClubSetupPrivacyTest`, `ClubWorkspaceIsolationTest`, `AdminRoleApplicationListTest`, `TrainerAuthorizationFollowupTest` und `TariffAccountAccessTest::test_third_party_token_self_service_is_unavailable`.
- **r41-geraete/airmius** · 56 PHP-Tests mit 1.513 Zusicherungen, darunter die [Versandprüfung](push-server-r40.md). 40 Flutter-Tests, darunter beide lokal angebundenen Abläufe aus `test/notification_sessions_test.dart`. Zwei Sitzungen, ein frisch eingerichteter Laravel-Server auf der Loopback-Adresse. [Verfügbare Gerätetests](location-device-r41.md).
- **r41-web/airmius** · 26 PHP-Tests mit 324 Zusicherungen und 24 JavaScript-Tests. Der [Browserbericht](web-isolation-r41.md) dokumentiert die zusätzlichen Edge- und Freigabeprüfungen einschließlich der Gegenprobe nach dem Fix.
- **chat-upload-hotfix/airmius** · [Support](support-clubs-r41.md), [Schutzmeldungen](safety-inbox-r41.md), [Standort](location-device-r41.md), [Sponsoring](sponsor-team-r41.md) und die [gemeinsamen Tests](../TEST_RESULTS.md). Die Teilläufe überschneiden sich mit den vollständigen Suiten. Ihre Testzahlen dürfen nicht addiert werden.

Die Rollenregeln wurden beibehalten. Als Entscheidungsvorschlag bietet sich für T15-01 die Freischaltung nach Genehmigung und für T17-01 der direkte Verwaltungszugriff auf den eigenen Verein ohne zusätzliche allgemeine Rolle an. Vor einer Änderung müssen bestehende Zugänge, Menüs und Einladungen mit dieser Regel geprüft werden.
