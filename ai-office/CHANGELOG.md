# Changelog

## PDF-Prüffälle für Airmius · 12. Dezember 2026

AI Office kennt die sechs vorrangigen PDF-Prüfprofile. Die im Bericht sichtbaren Profile führen echte lokale Prüfungen aus, darunter fünf Browserprofile und der isolierte Web-Servertest für die Beitragsrechnung mit Teilzahlung.

## Live-Prüfung für Ehrenamtsangebote · 12. Dezember 2026

- Die Projektplanung verarbeitet längere Prüfbegründungen und leere optionale Angaben. Fehler in Pflichtfeldern benennen das betroffene Feld.
- Offene Projektaufträge lassen sich mit aktualisierten Prüfprofilen neu planen. Frühere Prüfnachweise bleiben erhalten.
- Bedingte Nachprüfungen erscheinen als Folgeaufgaben. Zeitlimits gelten als nicht eindeutige Ergebnisse und lösen allein keinen Entwicklungsauftrag aus.
- Das Mitgliederprofil prüft auf Desktop, Tablet und Smartphone auch die Sichtbarkeit und die serverseitige Ablehnung von Bewerbungen aus dem Gastzugang und einem anderen Verein.

## Codex-Anmeldung am Projektauftrag · 12. Dezember 2026

- AI Office erkennt die mit der Windows-Desktop-App installierte Codex-CLI auch ohne deren Eintrag im Terminal-PATH.
- Der Projektauftrag kann den Anmeldestatus im geöffneten Dialog erneut prüfen und behält den eingegebenen Text.

## Direkte Projektaufträge aus dem Auftragstext · 12. Dezember 2026

- **Neuer Auftrag** startet bei Airmius mit der vorausgewählten Projektleitung. **Einzelprüfung** öffnet die feste Profilwahl und kann den Auftragstext in einen Projektauftrag übernehmen.
- Namentlich gewünschte Zuweisungen werden mit Team und Rollen abgeglichen. Bei einem Konflikt fragt die Projektleitung nach.

## Projektleitung und automatische Nachprüfung · 12. Dezember 2026

- Projektaufträge mit Codex-Planung, fachlichen Rückfragen, automatischer Zuweisung und lokalen Nachweisen.
- Mehrere Entwicklungsaufträge pro Projektziel. Ausgewählte Dateien, Änderungsvorschläge und Freigaben bleiben je Teilauftrag getrennt. Das Büro startet die Nachprüfung nach der letzten lokalen Übernahme.
- Ergänztes Prüfprofil für Ehrenamtsangebote, die nur für Vereinsmitglieder sichtbar sind.

## Prüfumfang und Ehrenamtsangebote · 12. Dezember 2026

- Prüfprofil und Auftragstext im Formular, Auftragsverlauf und Bericht sichtbar gemacht. Erfolgreiche Prüfaufträge erhalten den Status **Prüfprofil bestanden**.
- Das Profil **Ehrenamtsangebot und Bewerbungen prüfen** deckt Veröffentlichung, Bewerbungen durch einen Sportler und einen Gast sowie den Eingang im Verein ab.

## Auftragsstart und Canva-Zuständigkeit · 12. Dezember 2026

- Automatische Zuweisung neuer Aufträge mit Node 24 korrigiert.
- Beim Canva-Handbuch die Person aus **Handbuch und Dokumentation** auswählen. Dialog und Auftragsverlauf zeigen die separat zugewiesene Vorprüfung.
- Das Auftragsformular zeigt, wie Auftragsbeschreibung und festes Prüfprofil zusammenwirken.

## Mitarbeiter und Entwicklungsaufträge · 12. Dezember 2026

- Verwaltung zum Hinzufügen, Umbenennen, Wechseln der Rolle, Entfernen und Wiederherstellen von Mitarbeitern. Eigene Mitarbeiter können vorhandene Airmius-Prüfprofile übernehmen.
- Entwicklungsaufträge mit lokaler Dateisuche, expliziter Quellfreigabe, Codex-Änderungsvorschlag in einer Dateikopie, Diff, Syntaxprüfung und freigegebener lokaler Übernahme.
- Direkte Canva-Anbindung für Handbuch-Textfelder über registrierte Canva-App, OAuth, Bearbeitungsentwurf, Vorschau und separate Speicherung.

## Airmius-Arbeitsprojekt · 12. Dezember 2026

- Airmius im lokalen Büro verknüpft und Lumen Notes aus der aktiven Projektliste archiviert.
- Rollenaufträge für Sportler, Trainer, Sponsor und Verein, UX, UI, Web, Laravel, Flutter und Dokumentation eingeführt.
- Bestehendes Canva-Handbuch als ersten Auftrag hinterlegt. Der lokale Sponsor- und Vereinstest stellt Nachweise für die Redaktion bereit.

## 0.1.0 · 12. Dezember 2026

- [Einsteigeranleitung](TUTORIAL.md) für den Start unter Windows, die manuelle Lumen-Übung, den assistierten Ablauf und die Prüfung einer eigenen lokalen Testseite ergänzt.
- Eigenständige lokale AI-Office-Anwendung mit Vue-Büro und vier interaktiven Arbeitsplätzen für die Geschäftsführung, Orion, Leo und Benjamin.
- Lokale Anmeldung, SQLite, Projektverbindung, Codex-CLI-Adapter und sichtbare Freigaben.
- Chromium-Prüfung mit Screenshots und Playwright-Traces. Synthetisches Testprojekt mit echter Fehlerreproduktion, syntaktisch überprüfter Änderung und unabhängigem Wiederholungstest.
- Persistenter Verlauf, Deduplizierung bestätigter Tickets, Markdown-Berichte und Not-Aus.
