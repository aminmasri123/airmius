# Arbeitsanweisungen für Airmius

Lies zuerst die [Projektübersicht](docs/PROJECT_OVERVIEW.md) und die zum Auftrag passenden Fachdokumente. Im Unterverzeichnis gelten zusätzlich die dort vorhandenen Arbeitsanweisungen. Prüfe bei Abweichungen zwischen Dokumentation und Implementierung den aktuellen Code und die Tests. Halte den Widerspruch mit Quelle und Datum fest.

## Dauerhafte Arbeitsregeln

1. Identifiziere relevante Fehler und Verbesserungspotenziale selbstständig. Halte Funde außerhalb des Auftrags fest und beachte den vereinbarten Änderungsumfang.
2. Lies frühere Entscheidungen, bekannte Fehler und Testbefunde zum betroffenen Bereich. Übernimm dokumentierte Regeln bei Folgearbeiten und verhindere die Wiederkehr behobener Fehler durch gezielte Regressionstests.
3. Prüfe bei Änderungen auch zusammenhängende Abläufe. Berücksichtige abhängige Seiten, API-Clients, Berechtigungen, Daten, Benachrichtigungen und Hintergrundjobs, soweit sie betroffen sind.
4. Berücksichtige Desktop, Tablet und Smartphone. Prüfe bei betroffenen gemeinsamen Funktionen das responsive Web und die relevanten Flutter-Oberflächen.
5. Achte auf modernes, konsistentes UI/UX. Nutze bestehende Komponenten, Theme-Tokens und Interaktionsmuster. Berücksichtige Barrierefreiheit, Übersetzungen und RTL.
6. Prüfe Benutzerrollen, Besitz- und Aktionsrechte sowie Mandantentrennung serverseitig. Teste zulässige und verweigerte Zugriffe mit getrennten Vereins-, Team-, Sponsor- und gegebenenfalls Familienkontexten.
7. Führe für Änderungen passende Tests tatsächlich aus. Dokumentiere Datum, Stand, Umgebung, Befehl oder manuellen Ablauf, Ergebnis und betroffene Prüffälle in [TEST_RESULTS.md](docs/TEST_RESULTS.md).
8. Kennzeichne relevante nicht ausgeführte, übersprungene und blockierte Prüfungen ausdrücklich. Gib den Grund an. Erfinde keine Funktionen, Testergebnisse oder Freigaben.
9. Aktualisiere nach jeder wesentlichen Änderung die passenden Projektdokumente und den [Changelog](docs/CHANGELOG.md). Markiere erledigte Punkte in der [laufenden MVP-Checkliste](docs/AIRMIUS_MIKRO_CHECKLISTE_MVP.md), sobald sie im jeweiligen Auftrag tatsächlich erledigt sind. Bewahre vorhandene fachliche Anweisungen und Nachweise.
10. Verwende niemals produktive Daten für destruktive Tests. Nutze für solche Prüffälle ausschließlich freigegebene isolierte Testumgebungen und synthetische Daten.
11. Hole vor jedem Deployment, Git-Push und jeder destruktiven Datenbankoperation die ausdrückliche Zustimmung des Auftraggebers ein. Prüfe bei jedem Testlauf die Zielumgebung, bevor du Befehle mit Datenbank- oder Providerzugriff startest.
12. Unterscheide bestätigte Fehler, Vermutungen und Verbesserungsvorschläge. Erfasse Fehler und Verdachtsfälle mit ihrem Nachweisgrad in [KNOWN_BUGS.md](docs/KNOWN_BUGS.md) und geplante Prüfungen oder Verbesserungen in [BACKLOG.md](docs/BACKLOG.md).

## Datenschutz, Jugendschutz und Sportpraxis

- **DSGVO und Datenschutz.** Prüfe bei Änderungen an personenbezogenen Daten den Zweck, die dokumentierte Rechtsgrundlage, Datenminimierung, datenschutzfreundliche Voreinstellungen sowie Zugriff, Aufbewahrung und Löschung. Berücksichtige Gesundheitsdaten und Standortdaten besonders. Halte offene Rechtsfragen im bestehenden Verfahren zur juristischen Prüfung fest. [Datenschutzrechte](docs/PRIVACY_RIGHTS_PROCESS.md), [Legal Review Pack](docs/LEGAL_REVIEW_PACK.md).
- **Kinder- und Jugendschutz.** Prüfe bei betroffenen Funktionen, was Minderjährige, zugeordnete Erziehungsberechtigte und andere Erwachsene sehen und tun können. Berücksichtige insbesondere Profile, Fotos, Standortfreigaben, Nachrichten, Meldungen, Blockierungen und Werbung sowie die dokumentierten Einwilligungs- und Widerrufsabläufe. [Familienzugriff](app/Services/GuardianChildRelationshipService.php), [Legal Review Pack](docs/LEGAL_REVIEW_PACK.md).
- **Rollen und Sportarten.** Prüfe die betroffenen Abläufe aus Sicht von Sportlern, Trainern, Vereinsverantwortlichen, Sponsoren und gegebenenfalls Erziehungsberechtigten. Leite Zugriffe aus den konkreten Rollen und Zuständigkeiten ab. Gestalte gemeinsame Abläufe für alle in Airmius unterstützten Sportarten. Berücksichtige Einzel- und Teamsport sowie die jeweils betroffene Disziplin. Prüfe benötigte Verbandsregeln anhand der zuständigen Fachquellen und kennzeichne offene Annahmen. [Technische Rollenmatrix](app/Support/AirmiusRoleMatrix.php), [Sportartenmodell](app/Models/Sport.php), [Testplan](docs/TEST_PLAN.md#regression-rund-um-die-änderung).

## Projektgedächtnis

| Aufgabe | Einstieg |
| --- | --- |
| Projekt, Struktur und weiterführende Quellen verstehen | [Projektübersicht](docs/PROJECT_OVERVIEW.md) |
| Routen, Datenmodell, Rollen und Berechtigungen nachvollziehen | [Architektur](docs/ARCHITECTURE.md) |
| Fachabläufe und ihre Implementierung finden | [Funktionen](docs/FEATURES.md), [Funktionsindex](docs/FUNCTIONS_INDEX.md) |
| Oberfläche und Interaktionen ändern | [UI/UX-Richtlinien](docs/UI_UX_GUIDELINES.md) |
| Tests auswählen und Ergebnisse nachschlagen | [Testplan](docs/TEST_PLAN.md), [Testergebnisse](docs/TEST_RESULTS.md), [Testkonten](docs/TEST_ACCOUNTS.md) |
| Offene Arbeit, Befunde und Entscheidungen verfolgen | [Backlog](docs/BACKLOG.md), [Bekannte Fehler](docs/KNOWN_BUGS.md), [Changelog](docs/CHANGELOG.md) |

Verwende die bestehenden fachlichen Verträge und Runbooks als Detailquellen. Achte in einem bereits bearbeiteten Arbeitsbaum auf fremde lokale Änderungen und halte den eigenen Diff im vereinbarten Umfang.
