# Installation

## In diesem Checkout

Der Airmius-Arbeitsbereich enthält die für diesen Stand passenden Node-Abhängigkeiten und Playwright-Chromium. npm und Node lösen diese Pakete aus dem übergeordneten `node_modules` auf, solange `ai-office` keine eigene Installation hat.

```powershell
cd ai-office
npm.cmd run build
npm.cmd start
```

## Eigenständige Installation

Node ab 24.12 und npm bereitstellen, dann aus diesem Ordner starten.

```powershell
npm.cmd ci
$env:PLAYWRIGHT_BROWSERS_PATH = '0'
npx.cmd playwright install chromium
npm.cmd run build
npm.cmd start
```

Öffne den vollständigen Link aus dem Terminal. Das Standardziel ist `localhost:43031`. Der Prozess läuft im Terminal und kann mit **Strg+C** beendet werden. Im Airmius-Checkout erscheint Airmius unter **Projekte**. Die Rollenprofile verwenden die lokalen Entwicklungswerkzeuge und den isolierten Testserver.

Für assistierte Aufgaben benötigt AI Office die lokale ChatGPT-Anmeldung der Codex-CLI. Unter Windows findet AI Office bei Bedarf die CLI in der installierten Codex-Desktop-App. Eine separat installierte CLI kann über `PATH` oder `AI_OFFICE_CODEX_BIN` ausgewählt werden. Im Projektauftrag prüft **Codex-Verbindung prüfen** die Anmeldung erneut, während der Entwurf geöffnet bleibt. [Codex-Authentifizierung](https://learn.chatgpt.com/docs/auth)

| Option | Zweck |
| --- | --- |
| `AI_OFFICE_PORT` | Abweichender lokaler Port. |
| `AI_OFFICE_DATA_DIR` | Eigenes Laufzeitverzeichnis für Datenbank und Nachweise. |
| `AI_OFFICE_CODEX_BIN` | Pfad zur offiziell installierten CLI bei abweichendem Programmort. |
| `AI_OFFICE_DEMO` | Mit `1` startet der separate Lernmodus. Wähle für ihn ein eigenes `AI_OFFICE_DATA_DIR`. |
| `AI_OFFICE_FLUTTER_SDK` | Optionaler Pfad zu einem bereits eingerichteten Flutter-SDK. Das lokale Schwesterverzeichnis `airmius-tools/flutter` wird automatisch erkannt. |
| `PLAYWRIGHT_BROWSERS_PATH` | Pfad einer gegebenenfalls bereits eingerichteten Browserinstallation. Standard ist die lokale Playwright-Installation. |
| `AI_OFFICE_BROWSER_CHANNEL` | Optionaler bereits installierter Chromium-Kanal wie `chrome` oder `msedge`. Die Abnahme verwendet das mit Playwright installierte Chromium. |

Der Büroserver verwendet Node und eine eigene SQLite-Datei. Die verknüpften Airmius-Browserprofile brauchen die vorhandene lokale Laravel-Umgebung, PHP und synthetische Testdaten. Die Flutter-Prüfung greift auf das bereits eingerichtete SDK zu.

## Canva direkt verbinden

1. Richte im Canva Developer Portal eine eigene App mit aktiviertem **Canva MCP** ein. Hinterlege als Redirect-URL für den Standardport genau `http://127.0.0.1:43031/api/canva/callback`. Verwende bei einem abweichenden Büroport die dazu passende Redirect-URL. Die App braucht Zugriff auf Design-Metadaten und Design-Inhalte in der persönlichen Canva-Sitzung. [Offizielle Canva-Einrichtung](https://www.canva.dev/blog/developers/canva-mcp-ga/)
2. Setze vor dem Start des Büroservers die Umgebungsvariablen `AI_OFFICE_CANVA_CLIENT_ID` und `AI_OFFICE_CANVA_CLIENT_SECRET` im lokalen PowerShell-Prozess. Gib das Secret nur lokal ein.

   ```powershell
   $env:AI_OFFICE_CANVA_CLIENT_ID = Read-Host 'Canva Client-ID'
   $env:AI_OFFICE_CANVA_CLIENT_SECRET = Read-Host 'Canva Client-Secret' -MaskInput
   npm.cmd start
   ```

3. Öffne im Büro **Projekte → Airmius → Canva-Handbuch bearbeiten** und wähle **Canva-Konto verbinden**. Melde dich auf der offiziellen Canva-Seite an und erteile der App die Berechtigung. AI Office hält die OAuth-Tokens im Arbeitsspeicher. Nach einem Neustart verbindet sich die Geschäftsführung erneut. [Canva-Zugriff und Berechtigungen](https://www.canva.dev/docs/apps/mcp/access/)

Direkt im Büro können vorhandene Textfelder auf festen Handbuchseiten ersetzt werden. Die Vorschau zeigt den alten und neuen Text und, wenn Canva eines liefert, das Seitenbild. Die Bearbeitung wird erst mit **In Canva speichern** übernommen.
