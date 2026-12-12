# AI Office

AI Office ist ein lokal betriebenes Kontrollzentrum mit einem interaktiven Pixel-Art-Büro. Im Airmius-Checkout ist das lokale Airmius-Repository als Arbeitsprojekt eingerichtet. Zugewiesene Rollen führen konkrete lokale Prüfungen aus und zeigen Browsernachweise und Werkzeugausgaben im Auftrag.

Wenn du zum ersten Mal mit AI Office arbeitest, beginne mit [AI Office von Grund auf](TUTORIAL.md). Dort findest du die Windows-Schritte, eine Übung und Beispiele für deinen Arbeitsalltag.

## Start im Airmius-Arbeitsbereich

```powershell
cd ai-office
npm.cmd run build
npm.cmd start
```

Öffne den im Terminal ausgegebenen Link vollständig. Er meldet dich als lokale Geschäftsführung an. Für eine eigenständige Installation und Browser-Setup siehe [Installation](INSTALLATION.md).

## Mit Airmius arbeiten

1. Öffne **Projekte** und wähle **Airmius → Im Büro öffnen**.
2. Der erste Auftrag wartet unter **Aufträge & Tests**. Er prüft, wie Vereinsverantwortliche offene Partnerschaftsanfragen finden und bearbeiten. **Handbuchtest starten** führt diesen Ablauf mit isolierten Konten aus.
3. Für **Einzelprüfung → Canva-Handbuch fortsetzen** wählst du unter **Handbuchverantwortung** eine Person aus der Rolle **Handbuch und Dokumentation**. Der Dialog zeigt, wer die Vorprüfung aus den **Sponsor- und Vereins-Tests** übernimmt. Nach bestandenem Test erhält die Redaktion Prüfergebnisse, Bilder und den Link **Handbuch in Canva öffnen**. Nach der Bearbeitung im bestehenden Canva-Design bestätigt die Geschäftsführung die Speicherung im Büro.
4. Unter **Einzelprüfung** steht **Prüfprofil** für die ausgeführten Schritte. Wähle **Ehrenamtsangebot und Bewerbungen prüfen**, um die öffentliche Veröffentlichung und zwei Bewerbungen zu testen. Das Büro zeigt **Prüfprofil bestanden** sowie das Profil im Verlauf und im Bericht. Über **Zum Projektauftrag wechseln** kannst du deinen Text an die Projektleitung übergeben.

Weitere autorisierte Loopback-Testseiten lassen sich für eine Überschriftenprüfung verbinden. Lumen Notes ist im Airmius-Arbeitsbereich archiviert. Der separate Lernmodus mit eigener Datenbank ist in der [Einsteigeranleitung](TUTORIAL.md) beschrieben.

## Ein Ziel an die Projektleitung geben

1. Öffne **Projekte → Airmius → Im Büro öffnen → Neuer Auftrag**. Die Standard-Projektleitung ist vorausgewählt. Du kannst im Büro auch die Projektleitung anklicken und **Projektziel erteilen** wählen.
2. Beschreibe das gewünschte Ergebnis. Ein mögliches Ziel lautet „Prüfe, dass ein Verein Ehrenamtsangebote öffentlich oder nur für Mitglieder veröffentlichen kann. Sportler sollen sich bewerben können. Gäste dürfen nur öffentliche Angebote sehen und sich darauf bewerben.“
3. Bestätige die Übergabe des Auftragstexts, der Prüfprofile und der Rollen deiner genannten Mitarbeiter an Codex. Klicke **Projektauftrag starten**. Die Projektleitung plant und startet die passenden lokalen Prüfungen. Du kannst im Text jemanden für eine Teilaufgabe nennen. Bei einer unpassenden Rolle fragt die Projektleitung nach. Fragen, Rollen, Prüfberichte und offene Abnahmepunkte stehen im Auftragsdetail.
4. Bei geplanten Änderungen stellt das Büro die Dateiauswahl für den jeweiligen Teilauftrag zusammen. Gibt es eine Rückfrage, kannst du sie im Auftrag beantworten. Prüfe den Dateiumfang vor der Quellfreigabe. Öffne anschließend **Diff ansehen** und übernimm die Änderung bei Zustimmung. Sobald alle vorgesehenen Änderungen übernommen sind, führt das Büro die Nachprüfung aus.

Der Projektauftrag arbeitet mit verfügbaren Prüfprofilen. Für Fälle außerhalb ihrer Abdeckung kann die Projektleitung offene Abnahmepunkte ausweisen. Sobald ein passendes Profil ergänzt wurde, kannst du über **Mit Codex neu planen** denselben Auftrag mit dem neuen Prüfumfang starten. Die bisherigen Ergebnisse bleiben im Verlauf. Deine Freigaben zur Quellübermittlung und lokalen Übernahme gelten jeweils für den angezeigten Teilauftrag.

Für den Airmius-Prüfkatalog kannst du die Fall-ID im Auftragstext nennen oder unter **Einzelprüfung** das entsprechende Profil wählen, etwa **T37-10 Plan, Protokoll und Trainerfeedback prüfen**. Der Bericht weist den geprüften Ablauf und die Zuständigkeit aus. [Webprüfmatrix](../docs/qa/airmius-web-pruefmatrix.csv)

## Team und freie Aufträge

- Öffne **Mitarbeiter → Mitarbeiter hinzufügen**, gib einen Namen ein und wähle die Rolle. Im Team kannst du den Namen und die Rolle bearbeiten. **Löschen** entfernt einen Mitarbeiter aus dem aktiven Team. Unter **Entfernte Mitarbeiter** kannst du ihn wiederherstellen. Auftragsverläufe behalten die ursprüngliche Zuordnung.
- Öffne **Entwicklungsauftrag**, wähle Entwickler, Aufgabe und Quelldateien. Über **Dateien suchen** findest du passende Pfade im Checkout. Für eine neue Datei schreibst du `neu:` vor den Pfad. Nach **Entwurf anlegen** prüfst du die Dateiliste und gibst die Übermittlung an Codex frei.
- AI Office erstellt den Vorschlag in einer lokalen Arbeitskopie der ausgewählten Dateien. Unter **Diff ansehen** prüfst du die Änderungen und Syntaxergebnisse. **Diff lokal übernehmen** schreibt die ausgewählte Änderung erst nach deiner Freigabe in den Airmius-Checkout. Ein gewähltes Prüfprofil läuft anschließend lokal.
- Unter **Projekte → Airmius → Canva-Handbuch bearbeiten** kannst du nach der eigenen Canva-Anmeldung eine feste Seite öffnen, ein Textfeld bearbeiten, die Vorschau prüfen und das Handbuch speichern. Die einmalige Verbindung steht in der [Installation](INSTALLATION.md#canva-direkt-verbinden).

[Architektur](ARCHITECTURE.md) · [Roadmap](ROADMAP.md) · [Aufgaben](TASKS.md) · [Fortschritt](PROGRESS.md) · [Entscheidungen](DECISIONS.md) · [Sicherheit](SECURITY.md) · [Tests](TESTING.md) · [Changelog](CHANGELOG.md) · [Installation](INSTALLATION.md) · [Fehlerbehebung](TROUBLESHOOTING.md)
