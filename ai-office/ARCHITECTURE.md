# Architektur

```mermaid
flowchart LR
    UI["Vue · Pixel-Art-Büro"] -->|HTTP| Server["Node · lokaler Dienst"]
    Server -->|Änderungssignal per SSE| UI
    Server --> Store["SQLite · Aufträge, Tickets und Ereignisse"]
    Server --> CLI["Codex CLI · Orion und Leo"]
    Server --> QA["Playwright · Benjamin"]
    QA --> Fixture["Isolierte Lumen-Kopie oder freigegebene lokale Testseite"]
    QA --> Evidence["Screenshots und Traces"]
```

- Vue kompiliert mit Vite in statische Assets. Ein responsiver Canvas zeichnet das originale Büro. Semantische HTML-Schaltflächen machen Avatare und Navigation unabhängig von der Canvas-Grafik bedienbar.
- Ein Node-Prozess liefert die Vue-Seite aus, verwaltet Authentifizierung, REST-Endpunkte, SSE und die Zustandsübergänge. SQLite enthält Projekte, Aufträge, bestätigte Tickets und eine Ereignischronik. Jeder aktive Lumen-Auftrag erhält eine unabhängige Arbeitskopie und ein eigenes Nachweisverzeichnis.
- `provider.mjs` implementiert die Schnittstelle `status()` und `run({prompt, schema, signal, emit})`. Die CLI meldet strukturierte JSONL-Ereignisse. Relevante Meldungen, Werkzeugausführungen und verfügbare Token werden übernommen. Planung und Vorschlag laufen sequenziell. Ein Lauf darf zu einer Zeit arbeiten.
- `workflow.mjs` steuert Freigaben, Browsertest, zweite Reproduktion, Ticket-Zuweisung, Vorschlag, Quelländerung, Syntaxprüfung und unabhängigen Wiederholungstest. SQLite schreibt Status, Ticket und Zustandsereignis jeweils zusammen. Ein wartender Auftrag übersteht einen Neustart. Ein unterbrochener aktiver Auftrag erhält einen eindeutigen Status.
- Screenshots zeigen echte Chromium-Bilder an Testschritten. Lumen speichert vollständige Playwright-Traces pro Prüfphase. Externe lokale Testprojekte speichern nur die aufgenommenen Browserbilder und den vereinbarten Prüfstatus. Der Bericht enthält Zeitstempel, erwartete und beobachtete Ergebnisse sowie Links auf geschützte Nachweise.

## Airmius-Arbeitsprojekt

`airmius.mjs` enthält die festen Zuordnungen zwischen Rolle, erlaubtem Kommando und Prüfprofil. Der Testbrowser nutzt vorhandene Airmius-Playwright-Szenarien in Desktop-, Tablet- und Smartphone-Größe. Eine vorhandene Instanz kann nach erfolgreicher Prüfung ihres Isolationsheaders weiterverwendet werden. Ansonsten startet Playwright die Testinstanz. PHPUnit verwendet eine SQLite-Datenbank im Speicher. Flutter greift offline auf das vorhandene SDK und das vorhandene Paketprofil zu.

Der Lauf speichert Titel und vorhandene Umfangsangaben des gewählten Prüfprofils zusammen mit dem Auftragstext. Verlauf und Bericht beziehen den Prüfstatus auf das Profil. Bei älteren Läufen wird der Profiltitel über die gespeicherte Profil-ID aufgelöst. Die aufgezeichneten Ergebnisse bleiben erhalten.

Beim ersten Start im Airmius-Checkout erscheint das verknüpfte Repository in der Projektliste. Das bisherige Lumen-Projekt erhält ein Archivmerkmal. Bereits geschriebene Ereignisse und Belege bleiben in der Datenbank. Der erste Airmius-Auftrag hat eine stabile ID und erscheint bei jeder Anmeldung im Projektverlauf.

Der Handbuchauftrag speichert die ausgewählte Dokumentationskraft als Verantwortliche. Eine aktive Kraft für Sponsor- und Vereins-Tests führt die Vorprüfung aus. Nach bestandenem Test geht der Auftrag mit den Nachweisen und dem bestehenden Canva-Link an die zugewiesene Redaktion über. Die Speicherung im Design wird durch die Geschäftsführung bestätigt. Der lokale Server speichert keine Canva-Zugangsdaten.

## Mitarbeiterverwaltung und Entwicklungsaufträge

Die Mitarbeiterliste liegt in SQLite. Neue Mitarbeiter erhalten eine stabile ID und eine ausführbare Rolle. Nur aktive Mitarbeiter mit passendem Rollenprofil können neue Aufträge erhalten. Bereits gestartete Aufträge speichern den Namen zum Zuweisungszeitpunkt. Entfernte Mitarbeiter sind aus dem aktiven Team ausgeblendet und wiederherstellbar.

Entwicklungsaufträge halten den Dateiumfang und Dateihashes getrennt vom Quelltext fest. Vor Freigabe liegen Kopien der ausgewählten Dateien unter `.runtime/runs/<id>/entwicklung/vorher`. Der Codex-CLI-Lauf erhält an der Quellfreigabe den Auftrag und die ausgewählten Texte. Shell, Bildzugriff und Websuche sind für diesen Lauf deaktiviert. Antworten enthalten eindeutige Textänderungen für freigegebene Pfade. AI Office schreibt sie zunächst nach `nachher`, validiert unterstützte Dateiformate und generiert einen lokalen Git-Diff.

Bei der Übernahme prüft AI Office den Git-Checkout und die Ausgangshashes erneut. `git apply --check` und `git apply` verwenden den überprüften Diff. Gewählte Browsertests bauen danach die isolierten Web-Assets neu. Die Laufdaten unterscheiden die lokale Übernahme von der separat ausgeführten Regression.

## Projektaufträge

Der Projektauftrag übermittelt nach Zustimmung Ziel und Antworten sowie die verfügbaren Profile und die letzten zusammengefassten Prüfergebnisse an den Planungsadapter. Die Antwort kommt als strukturierter Plan mit Rückfrage, Prüfprofilen, Entwicklungsaufgaben und offenen Abnahmepunkten zurück. Der Server validiert die Profile und Rollen anhand des Katalogs. Ein Browser- oder Werkzeuglauf startet nur über einen festen lokalen Runner.

Die Ausgangsprüfung, Entwicklungsaufgaben und Nachprüfung bleiben mit Mitarbeiter und Zuständen im Projektauftrag gespeichert. Nach der Ausgangsprüfung bereitet der Server bedingte und ausdrücklich angeforderte Änderungen nacheinander vor. Er löst vorgeschlagene Dateinamen lokal auf und verwendet den vorhandenen Entwicklungsablauf mit Arbeitskopie, Quellfreigabe, Syntaxprüfung und Diff-Freigabe. Die Freigaben sind an den jeweiligen Dateisatz und bei der Übernahme an den Diff gebunden. Nach allen freigegebenen Änderungen startet das Büro den lokalen Build und die geplanten Nachprüfungen. Nicht abgedeckte Punkte bleiben offen.

Bei einer Unterbrechung kann die Geschäftsführung den Auftrag an der gespeicherten Phase fortsetzen. Bereits verbuchte Prüfschritte werden dabei übersprungen. Eine eventuell vor dem Stopp angewendete Änderung wird anhand der gespeicherten Kandidatendateien geprüft. Eine erneute Übernahme benötigt eine Freigabe.

## Direkte Canva-Verbindung

Der lokale Dienst hält OAuth mit PKCE und die Canva-Transaktion im Arbeitsspeicher. Für das bestehende Airmius-Handbuch listet AI Office die erlaubten MCP-Werkzeuge beim Verbindungsaufbau. Es nutzt die öffentliche Folge Transaktion öffnen, Textänderung im Entwurf prüfen und erst nach Klick speichern. Die öffentliche Canva-Verbindung braucht eine eigene registrierte App und die Anmeldung des Kontos mit Bearbeitungsrechten. [Canva MCP](https://www.canva.dev/docs/apps/mcp/verify-app/)

## Zustandsfolge

Assistiert läuft der Auftrag über Planung und Planfreigabe. Der manuelle Modus beginnt beim Browsertest. Ein erstmals fehlgeschlagener Test wird in einem frischen Browserlauf wiederholt. Ein zweiter identischer Fehlschlag bestätigt ein Ticket. Bei Lumen folgt eine manuelle Zuweisung an Leo. Nach dem geprüften Vorschlag gibt die Geschäftsführung den Diff frei. Erst ein bestandener erneuter Test setzt das Ticket auf **Behoben**. Ein wiederholter Fehlschlag öffnet das Ticket erneut und beendet den Lauf.

Der Not-Aus persistiert die Sperre und sendet ein Abbruchsignal an den aktiven Browser oder CLI-Prozess. Eine bereits angewendete Änderung kann in der isolierten Kopie verbleiben. Der Verlauf dokumentiert die bis zum Abbruch tatsächlich ausgeführten Schritte.
