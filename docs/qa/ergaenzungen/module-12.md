# Modul 12 – Teams und Trainer

14.12.2026 · Windows · Arbeitsbaum auf c7b9165e1 · Teilprüfung mit synthetischen Daten.

## Befunde und Änderungen

- TeamsCenterScreen übergibt Team und ID an TeamDetailScreen. Vorher konnte bei Fehlern von GET /api/v1/teams/{id} das übergebene Modell wieder erscheinen. Der Zustand hing zudem an der ersten Anfrage. Der neue Schlüssel trennt Teams. Während der Anfrage und bei Fehler oder falscher Antwort-ID bleiben Kader und Aktionen verborgen. Erneut laden verwendet die aktuelle ID. Eine sofortige 403 beim Wiederholen löste im ersten Test eine unbehandelte Ausnahme aus. Der Future hat jetzt sofort einen Fehlerempfänger und liefert den Fehler weiterhin an FutureBuilder.
- TrainerCockpit/Index.vue setzte die Antwort auch beim erneuten Öffnen desselben Protokolls zurück. Der Entwurf bleibt dort erhalten, beim Zielwechsel werden Text und Fehler gelöscht. Das Eingabefeld erhält den Fokus. Während des Versands ist es gesperrt.
- Teams/Profile.vue zeigt lange Kadernamen mit Umbruch und automatischer Textrichtung. Der Profillink erhält einen sichtbaren Tastaturfokus.

## Prüfumfang

| Fälle | Nachweis und offene Abnahme |
| --- | --- |
| T09-07, T15-02, T37-10 | Node prüft die Entwurfslogik. TrainerCockpitController filtert den Kader. TrainingController::storeLogFeedback validiert 2 bis 3000 Zeichen, TrainingFeedbackService prüft canViewProtectedCaseFile und sperrt Entwürfe. Offen bleiben Teamwahl, Einladung, Planfreigabe, Zuweisung, erlaubtes Protokoll und Eingang der Antwort mit zwei Konten über Web und App. |
| T15-01, 07, 10, 11, 12 | Flutter prüft Trainerzugang und Antragslinks einschließlich gesperrter Rollen. Planübergabe, verpasste Einheiten, Entwicklung, Belastung, Verfügbarkeit, Entzug und Rücktritt mit offenen Seiten bleiben offen. |
| T23-01 bis 04, 10 | Teamliste mit Vereinsfilter im Widget geprüft. Anlegen, Profiländerung, Zuordnung, Einladungsannahme, Beitritt und Löschfolgen bleiben offen. |
| T23-05 bis 07, 11, T37-04 | Rollenangebote, Navigation und verweigerter Detailabruf beim Kontextwechsel im Widget geprüft. API-Routen für Wechsel und Einladungen in routes/api.php gesichtet. Offen sind serverseitige Annahme, Ablehnung, Vieraugenfreigabe, Entzug in Chat und Dateien, alle Teamtabs und Isolation zweier Vereine. |
| T23-08, 09 | Webprofil und Flutter-Strafenbereich im Code gesichtet. Anwesenheit, Statistik, eigene und fremde Gebühren sowie Kassenrechte bleiben offen. |
| T34, T35, T46 | 403 mit Wiederholung bei 320 × 640, doppelter Schrift und RTL-Richtung im Flutter-Test. Kein Nachweis für übersetzte RTL-Texte in diesem Test. Browser, physische Geräte, Desktop, Tablet, Tastatur, Screenreader, große Kader, Offlinebetrieb, konkurrierende Änderungen und Familienkontexte bleiben offen. |

## Lokale Prüfungen

- In mobile/airmius_mobile mit lokalem SDK und Pub-Cache lief `flutter test --no-pub --concurrency=1 --reporter expanded test/team_workspace_scope_test.dart test/team_role_offers_test.dart test/trainer_module_access_test.dart test/trainer_notification_routing_test.dart` nach Korrektur mit 12 bestandenen Tests. Offline-Paketauflösung änderte zwei Versionen im lokalen Paketstand und scheiterte danach an Windows-Symlinks. Lockdatei vor dem erfolgreichen Lauf zurückgesetzt. Kein Gerätebuild.
- `node --test tests/Browser/trainer-feedback.test.mjs` bestand mit einem Test. Beide Vue-Skriptblöcke bestanden `node --input-type=module --check`. Keine Template- oder Browserprüfung.
- PHP 8.4 prüfte TeamRoles::leadRoles mit Coach und Player sowie per php -l TrainingFeedbackService, TrainingLogAccessService, TeamRoleOfferService, TeamPenaltyController und TrainerCockpitController. Erfolgreich mit Startwarnungen zu veralteten session.sid-Einstellungen.
- vendor/autoload.php und lokale Vue-Abhängigkeiten fehlen. Keine Vollinstallation, keine Datenbank oder Anbieter. Ausstehend sind insbesondere TeamRoleOfferTest, TeamTransferRequestTest, MobileTeamPenaltyApiTest, TrainerResignationTest und tests/Browser/pdf-qa-training.spec.mjs. Keine vollständige MVP-Abnahme.
