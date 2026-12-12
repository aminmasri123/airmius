# Fehlerbehebung

| Zustand | Prüfung |
| --- | --- |
| Browser fordert einen Zugangsschlüssel an | Öffne den zuletzt ausgegebenen vollständigen Startlink. Verwende `localhost` als Host. Der Schlüssel wechselt nach jedem Serverstart. |
| `dist/index.html` fehlt | Starte im Verzeichnis `ai-office` den Build mit `npm.cmd run build`. |
| Playwright meldet fehlendes Chromium | Prüfe die Installation mit `$env:PLAYWRIGHT_BROWSERS_PATH = '0'; npx.cmd playwright install --list`. Nutze bei Bedarf die eigenständige Installation in [INSTALLATION.md](INSTALLATION.md). |
| Projektauftrag lässt sich wegen der Codex-Anmeldung nicht starten | Klicke im Dialog **Codex-Verbindung prüfen**. AI Office prüft die installierte CLI und ihre lokale Anmeldung. Sobald **ChatGPT-Anmeldung erkannt** erscheint, bestätige die Freigabe für den Auftragstext und starte den Auftrag. |
| Lokale Verbindung meldet `EACCES` | Der ausführende Windows-Prozess braucht Rechte für Loopback-Verbindungen. Die Codex-Tool-Sandbox dieser Sitzung blockierte unfreigegebene Loopback- und CLI-Statuszugriffe. |
| Verbundenes Projekt ist blockiert | Prüfe, dass die genaue lokale Testseite erreichbar ist, ohne Weiterleitung antwortet und die erforderlichen Ressourcen aus derselben Origin liefert. Login, Drittanbieterressourcen und serverseitige Änderungen gehören zum späteren Ausbau. |
| Auftrag wartet | Öffne **Aufträge & Tests** für Planfreigabe, Zuweisung oder Diff-Freigabe. |
| Not-Aus aktiv | Nach Sichtung des Verlaufs **Betrieb freigeben** wählen. Abgebrochene Aufträge bleiben als Nachweis im Verlauf. |
