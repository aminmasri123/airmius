# Sponsorenteam und Freigabe · Runde 41

15.12.2026 · T29-03 und Zusatzfall R30-30. Geprüft mit getrennten synthetischen Konten, lokalem Laravel, SQLite, Vue und Flutter.

## Ablauf zum Nachstellen

1. Als Inhaber im Sponsor-Cockpit „Team & Zugänge“ öffnen. Eine Person als Betrachter einladen. Solange die Einladung offen ist, hat sie keine Leserechte an den Organisationsdaten. Ein fremdes Konto kann die Einladung weder annehmen noch ablehnen.
2. Als Empfänger ablehnen. Nach erneuter Einladung annehmen. Die zweite Annahme wird abgewiesen. Die erste berechtigt zum Lesen. Nach bestätigter Änderung zu „Finanzen“ stehen die Finanzrechte zur Verfügung.
3. Im Web zuerst eine Rollenänderung abbrechen. Die bisherige Rolle bleibt ausgewählt. Ein Administrator darf weder einen weiteren Administrator ernennen noch dessen Rolle ändern oder den Zugang entfernen. Die beiden Oberflächen richten die Auswahl danach aus.
4. Als Inhaber den aktiven Zugang zum Inhaber machen. Der vorige Inhaber erhält einen Administratorzugang. Die Übertragung steht nur dem tatsächlichen Inhaber zur Verfügung. Beim Entfernen des vorigen Zugangs entfallen dessen Organisationsrechte. Das erneute Öffnen erzeugt für einen bereits verwendeten Antrag mit zugehörigem Erstellungsprotokoll kein weiteres Unternehmen.
5. Als unabhängige Prüfstelle den eingereichten Profilstand prüfen. Eine Entscheidung kann weder über das eigene Bearbeitungsformular noch durch eine bereits überholte zweite Entscheidung ersetzt werden.

## Befunde

Aktive Zugänge folgten unter bestimmten Umständen einer wiederverwendeten E-Mail-Adresse. Jetzt zählt die Kontokennung. Offene Einladungen mit Kontobezug verlangen zusätzlich die passende Adresse. Eine vor der Registrierung ausgesprochene Einladung kann weiterhin nach der Registrierung mit der passenden Adresse angenommen werden.

Die Oberfläche wertet für den Inhaberwechsel das neue Feld `capabilities.transfer_ownership` aus. Ein globaler Verwalter erhält durch eine fremde Übergabe keine frühere Inhaberrolle. Bei einer geänderten E-Mail-Adresse wird der bestehende Zugang des vorigen Inhabers aktualisiert. Der alte Kontostand darf nach einer Übergabe keinen neuen Inhaber herabstufen oder entfernen. Die Anwendung liest Organisation und betroffenen Zugang in gleicher Reihenfolge unter einer Datenbanksperre neu ein. Der neue Test reproduzierte zunächst eine veraltete Änderung und weist jetzt beide Varianten zurück.

Die Flutter-Einladung lässt sich mit schmalem Bildschirm scrollen und ohne spätere Zugriffe auf einen bereits freigegebenen Eingabecontroller abbrechen. Im Web übernimmt die Auswahl eine neue Rolle erst mit der Serverantwort.

## Prüfumfang

- [SponsorTeamAndReviewTest](../../tests/Feature/SponsorTeamAndReviewTest.php) verwendet für die wesentlichen Aktionen beide HTTP-Routengruppen. Zusammen mit SponsorOrganizationWorkspaceTest bestanden zuletzt 24 Tests mit 143 Zusicherungen. Die Prüfung mit vorab geladenem Stand reproduziert die Reihenfolge zweier Änderungen. Sie misst keine parallelen Sperrwartezeiten auf MariaDB.
- [Vue-Test](../../tests/Frontend/sponsorEvidence.test.mjs) kompiliert das Template und prüft die tatsächlichen Funktionen für Rollen, Übernahme und Abbruch. [Flutter-Tests](../../mobile/airmius_mobile/test/sponsor_profile_test.dart) und die Navigation zur Profilprüfung bestanden zusammen 34-mal. Die Oberfläche wurde hier auf Komponentenebene geprüft. Es gab keinen echten Einladungsversand.
- Die neue API muss vor Clients verfügbar sein, die den Inhaberwechsel über das zusätzliche Feld steuern. Ohne das Feld bleibt die Aktion ausgeblendet. Der Vertrag der [Sponsorenlisten](sponsor-list-followup.md) bleibt unverändert.
