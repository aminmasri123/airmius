# KI-Trainingspläne: Hintergrundaufträge und Übungsanleitungen

## Bereitstellung

Backend vor Web-Build und App veröffentlichen. Alte Clients können den synchronen Preview-Endpunkt weiterhin verwenden.

1. Migrationen ausführen: `php artisan migrate --force`.
2. Konfigurationscache aktualisieren: `php artisan config:cache`.
3. Auf Hostinger Shared Hosting startet der bestehende Laravel-Scheduler jede Minute bis zu drei getrennt gesperrte KI-Worker im Hintergrund. Jeder Slot hält eine Prozesssperre, wartet im Leerlauf und übernimmt den nächsten Auftrag nach spätestens einem Pollintervall von einer Sekunde bei verfügbarem Worker. Der Scheduler ersetzt beendete Prozesse beim nächsten Minutenlauf. Nach Deployments sorgt queue:restart für einen geordneten Wechsel. Den früheren separaten KI-Cron deaktivieren, sobald die neuen Scheduler-Worker nachweislich laufen, damit dieser keinen zusätzlichen Slot belegt. Der Scheduler-Cron bleibt aktiv. Bei Supervisor-Betrieb `AIRMIUS_AI_SCHEDULER_WORKERS=false` setzen.
4. Bestehende Worker nach Code-Updates neu starten (`php artisan queue:restart`). Der normale Mail-Worker verarbeitet die separate Queue nicht.
5. Der Laravel-Scheduler muss laufen. Er entfernt temporäre Vorschauen nach 24 Stunden täglich. Abruf ist bereits nach 24 Stunden gesperrt.
6. Web-Assets und neue App ausliefern, sobald der Worker geprüft ist.

Worker-Timeout 600 Sekunden, Datenbank-Queue retry_after 900 Sekunden. Ein Auftrag startet nur einmal, auch bei erneuter Zustellung. Ohne Start nach 3 Minuten zeigt der Statusabruf einen Fehler; laufende Aufträge werden nach 12 Minuten ohne Abschluss als fehlgeschlagen angezeigt. Die App begrenzt einzelne Statusabfragen auf 20 Sekunden und die Polling-Zeit auf 12 Minuten. Ein verspäteter, noch nicht gestarteter Auftrag generiert keinen Plan mehr.

## Verhalten

Clients senden `async: true` an den bestehenden Preview-Endpunkt. Dieser prüft Berechtigung und Sportprofil vor dem Einreihen. Pro Konto ist nur ein aktiver Auftrag zulässig. Die Antwort enthält UUID und Status, nicht den Plan. `GET /training/ai/generations/latest` (mobil mit `/api/v1` davor) ermöglicht Wiederaufnahme. Einzelabrufe akzeptieren ebenfalls nur Aufträge des angemeldeten Kontos. Kontext und Ergebnis sind verschlüsselt gespeichert. Eine abgeschlossene Vorschau erhält beim Abruf einen frischen, kontogebundenen Sicherheitsnachweis; die ausdrückliche Bestätigung zum Speichern bleibt notwendig.

Vorschauen werden beim erneuten Öffnen der KI-Erstellung angeboten. Die Wiederherstellung gilt 24 Stunden. Es gibt keine automatische Veröffentlichung und keine Fertig-Push-Benachrichtigung. Bei Verbindungsfehlern kann die Seite erneut geöffnet werden; keine zweite Generierung ist erforderlich.

Jede neue KI-Einheit muss konkrete Schritte mit Phase, Übung, Umfang, Ausführung, Intensität, Pause und Zeitbudget enthalten. Die vollständigen Anleitungen werden in das bestehende editierbare Beschreibungsfeld übertragen. Dadurch bleiben Speichern und ältere Ansichten kompatibel. Fehlende Schritte, reine Sammelbegriffe, fehlende Mengen, falsche Einheitenanzahl und unstimmige Gesamtdauern werden abgewiesen. Diese Strukturprüfung ersetzt keine sportfachliche Qualitätsbewertung. Bestehende Pläne werden nicht nachträglich verändert.

## Live-Abnahme

- Einen kurzen Plan erzeugen, Seite verlassen, App beenden und erneut öffnen: laufender Auftrag bzw. fertige Vorschau muss erscheinen.
- Doppelt klicken: nur ein Auftrag und eine Generierung.
- Als anderes Konto dieselbe UUID abrufen: 404, keinerlei fremde Inhalte.
- Alle Übungen aufklappen; Lauf-ABC muss benannte Übungen mit Umfang, Pausen und Ausführung enthalten.
- Vorschau als Entwurf speichern, erneut öffnen und Anleitungen vergleichen.
- Worker anhalten: Auftrag bleibt zunächst wartend und endet nach 3 Minuten im erklärten Fehlerzustand.
- Providerfehler und KI-Limit: verständliche Fehlermeldung, keine automatische Wiederholung des Jobs.

Zur Laufzeitanalyse werden die Dauer jedes Anbieteraufrufs und die Gesamtdauer des Auftrags protokolliert. Die Umstellung beseitigt die lange offene Clientanfrage; sie beweist noch keine kürzere KI-Rechenzeit. Dafür die neuen Messwerte im Livebetrieb vergleichen.

Die Generierung fordert höchstens drei Einheiten je API-Aufruf an, jeweils innerhalb einer Woche. Folgeabschnitte erhalten eine kompakte Zusammenfassung der vorherigen Einheiten und die Progressionslogik. Jeder Abschnitt durchläuft die Anleitung- und Anzahlprüfung; erst der vollständige Plan wird als Vorschau gespeichert. Abschnittsfortschritte stehen als `AI training section completed.` mit `completed_items` und `total_items` im Log. Einzelaufrufe haben maximal 180 Sekunden, alle Anbieter und Abschnitte gemeinsam ein Budget von 540 Sekunden innerhalb des 600-Sekunden-Workers. Lange Pläne können dieses Budget weiterhin überschreiten und werden dann vollständig abgewiesen; Teilpläne werden nicht als Erfolg ausgegeben. Die App zeigt bislang keinen Abschnittszähler.

Ein strukturell ungültiger Abschnitt erhält höchstens einen gezielten Korrekturversuch mit dem Validierungsgrund. Bereits geprüfte Abschnitte bleiben erhalten. Netzwerkfehler werden nicht automatisch wiederholt. Auch Korrekturen zählen zum gemeinsamen Zeitbudget und ihre zurückgemeldeten Tokens zur Nutzungsbilanz des erfolgreichen Plans. Die Prüfung wird nicht gelockert.

Die Abschnittsprüfung sammelt Fehler aller Einheiten für einen gemeinsamen Korrekturauftrag. Die Gesamtdauer wird aus den ausführbaren Schrittzeiten berechnet und auf volle Minuten aufgerundet; eine abweichende Summenangabe des Modells löst keinen weiteren KI-Aufruf aus. Übungen, Pausen und Schrittzeiten werden dabei nicht verändert. Die Anleitungprüfung bleibt für fehlende Phasen, unkonkrete Übungen und fehlende Angaben aktiv.

Live-Test 03.11.2026 auf Android über WLAN-Debugging: vier Wochen mit drei Einheiten über IONOS vollständig erstellt. Protokoll: 21:50:30 UTC 3/12, 21:52:32 6/12, 21:53:58 9/12, 21:55:29 12/12 und `AI training preview completed`. Gesamtdauer 385,612 Sekunden. Auf dem Handy wurden „12 Einheiten“, aufklappbare Übungsanleitungen und „Bereit zum Speichern“ geprüft. Die persönliche Bestätigung wurde nicht gesetzt; Speichern dieses Live-Plans ist damit noch nicht abgenommen. Die Laufzeit bleibt verbesserungsbedürftig; ein erfolgreicher Durchlauf belegt keine unbegrenzte Zuverlässigkeit oder sportfachliche Eignung.

## Laufzeitoptimierung 03.11.2026

Folgeabschnitte liefern nur Einheiten und neue Warnungen; die bereits vorhandene Planübersicht und aus Schritten abgeleitete Beschreibung werden nicht erneut angefordert. Nach der ersten Woche werden bei IONOS und höchstens drei Einheiten pro Woche jeweils zwei vollständige Wochen parallel angefordert. Beide erhalten dieselbe Progressionsgrundlage. Umfangreichere Wochen bleiben sequenziell. `airmius_ai.features.training_plan_generation.concurrency` kann auf 1 gesetzt werden, um die Parallelisierung zu deaktivieren (Standard 2).

Geprüfte Abschnitte werden für eine Stunde verschlüsselt im Laravel-Cache gespeichert. Der Schlüssel bindet Konto, Anbieter, Modell, Eingaben und Gateway-Kontext. Ein erneuter Versuch mit identischen Angaben kann daran anknüpfen; nach vollständiger Zusammenstellung wird der Zwischenstand entfernt. Die Berechtigungs- und Limitprüfung wird weiterhin ausgeführt.

Validierung: 22 Tests / 102 Assertions für Abschnittsgenerierung, Wiederaufnahme, kompakte Folgeantworten, parallele Wochen, Sicherheitsnachweise und Übungsanleitungen bestanden. Die Serverdatei wurde nach dem Speichern neu geladen und vollständig mit der getesteten lokalen Version verglichen. Die neue Live-Zeitmessung ist noch offen: Die ADB-Verbindung zum Handy wurde vor dem Test getrennt; ein neuer Start aus der App wurde angefragt. Die bisherige Referenz beträgt 385,612 Sekunden.

## Überwachte Worker und getrennte Warteschlangen

Die Vorlage `deploy/supervisor/airmius-training-ai.conf` ist für einen Linux-Host mit
Supervisor gedacht. Pfad, PHP-Binary und Benutzer an die Installation anpassen. Der
Worker muss denselben Release, Laravel-App-Key, Datenbank- und Cache-Zugang wie Web
und API nutzen. Zwei Prozesse sind für Anfragen bis 12 Einheiten reserviert; ein Prozess
bearbeitet längere Pläne, Fortsetzungen und die bisherige Queue. Diese Zahlen sind
Startwerte für Staging. Der Schwellenwert klassifiziert nach Größe, nicht nach garantierter Laufzeit.

Zuerst die Supervisor-Prozesse starten und einen Staging-Auftrag prüfen. Danach
`AIRMIUS_AI_SPLIT_QUEUES=true` für die annehmenden Instanzen setzen und den
Konfigurationscache neu laden. Nach der Umstellung den bisherigen KI-Cron abschalten,
sobald der neue Worker auch die bisherige Queue abarbeitet. Mail und Scheduler bleiben getrennt.
Bei einem Rollback den Schalter deaktivieren und die neuen Queues abarbeiten lassen.

Laststufen auf isoliertem Staging mit separatem IONOS-Kontingent und 20 verschiedenen
berechtigten Testkonten ausführen. Die Token-Datei bleibt außerhalb des Repositorys:

```sh
node scripts/measure-training-ai-capacity.mjs https://STAGING_ORIGIN /secure/qa-tokens.txt 5
node scripts/measure-training-ai-capacity.mjs https://STAGING_ORIGIN /secure/qa-tokens.txt 10
node scripts/measure-training-ai-capacity.mjs https://STAGING_ORIGIN /secure/qa-tokens.txt 20
```

Das Skript vergleicht Start unter 60 Sekunden, vollständig erzeugte Vorschauen und
Gesamtzeit getrennt nach 6 und 60 Einheiten. Startzeiten sind beobachtet und können
durch das Fünf-Sekunden-Abfrageintervall leicht höher ausfallen. Jede Stufe erst nach
leerer Warteschlange beginnen und Anbieter-429 in den serverseitigen Logs mitprüfen.
