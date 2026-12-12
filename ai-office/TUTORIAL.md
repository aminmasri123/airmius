# AI Office von Grund auf

Diese Anleitung führt dich durch den separaten Lernmodus von AI Office. Das mitgelieferte Übungsprojekt **Lumen Notes** ist eine kleine Notizseite mit einem vorbereiteten Fehler. AI Office prüft die Seite in einem echten Browser und verwendet für jeden Übungslauf eine eigene Kopie. Für das eingerichtete Airmius-Projekt und den ersten Canva-Auftrag kannst du direkt zum [Airmius-Einstieg](README.md#mit-airmius-arbeiten) wechseln.

## 1. Was AI Office für dich tut

Du kennst die Situation vielleicht aus deinem Arbeitsalltag. Jemand ändert eine Website und du willst wissen, ob das vereinbarte Ergebnis im Browser wirklich sichtbar ist. In AI Office legst du dafür einen Auftrag an. Die Ergebnisse und deine Entscheidungen bleiben im Verlauf, sodass du später nachvollziehen kannst, was geprüft wurde und was dabei herauskam.

| Begriff | Bedeutung für dich |
| --- | --- |
| **Projekt** | Die Seite oder Anwendung, um die es geht. In dieser Anleitung ist das zunächst Lumen Notes. |
| **Auftrag** | Ein konkreter Arbeitsvorgang mit einem erwarteten Ergebnis. |
| **Test** | Eine Prüfung im Browser. Das Programm öffnet die Seite und prüft das vereinbarte Ergebnis. |
| **Ticket** | Der Fehlerbericht zu einem Ergebnis, das sich in einem zweiten Lauf wiederholen ließ. |
| **Freigabe** | Deine Zustimmung zu einem konkreten nächsten Schritt. |
| **Nachweis** | Ein gespeichertes Testergebnis, Browserbild oder eine Aufzeichnung, die du später öffnen kannst. |

Die Figuren geben den Rollen im Ablauf einen sichtbaren Platz. **Du** entscheidest. **Orion** erstellt im assistierten Modus den Arbeitsplan mit Codex. **Benjamin** führt die eigentliche Browserprüfung mit Playwright aus. **Leo** bereitet die Korrektur im Übungsprojekt vor. Im manuellen Modus ist die Korrektur vorgegeben. Im assistierten Modus schlägt Codex sie vor.

**Codex** ist der KI-Dienst für Planung und Vorschläge. **Playwright** ist das Werkzeug, das den Browser bedient und überprüft, was auf der Seite sichtbar ist. Du kannst im manuellen Modus anfangen und den Browserteil kennenlernen, bevor du Codex hinzunimmst.

## 2. AI Office unter Windows öffnen

1. Öffne das Windows-Startmenü, tippe **PowerShell** ein und öffne die Anwendung. PowerShell ist das Fenster, in dem du die folgenden Befehle eingibst.
2. Kopiere die folgenden Zeilen einzeln in PowerShell. Drücke nach jeder Zeile **Enter**.

   ```powershell
   Set-Location 'C:/Users/pcc/Documents/Codex/airmius/ai-office'
   npm.cmd run build
   $env:AI_OFFICE_DEMO = '1'
   $env:AI_OFFICE_DATA_DIR = "$PWD/.runtime/lernmodus"
   npm.cmd start
   ```

   Die ersten beiden Zeilen wechseln in den Programmordner und bereiten die Oberfläche vor. Die nächsten beiden wählen den Lernmodus und dessen eigene Datenbank. Die letzte startet AI Office. Lass das Fenster geöffnet. Nutze für den Airmius-Arbeitsmodus anschließend ein neues PowerShell-Fenster.

3. Kopiere im Terminal die **vollständige Adresse**, die nach dem Start ausgegeben wird. Füge sie oben in die Adresszeile deines Browsers ein. Standardmäßig beginnt sie mit `http://localhost:43031/#`. Der Teil nach `#` ist dein lokaler Zugangsschlüssel. Verwende den Link privat. Bei einem Neustart bekommst du einen neuen Link.
4. Jetzt solltest du **Virtuelles Büro** sehen. Der grüne Punkt **Live verbunden** zeigt die Verbindung zwischen Browser und AI Office. Bei den Figuren erkennst du, wer gerade arbeitet. Wenn du eine Figur anklickst, zeigt das **Command Center** rechts ihre Aktivitäten.

Öffnet sich das Büro nicht, prüfe zuerst, ob PowerShell noch läuft und ob du den neuesten vollständigen Startlink kopiert hast. Wenn ein Befehl eine Fehlermeldung ausgibt, findest du Hilfe in der [Installation](INSTALLATION.md) und der [Fehlerbehebung](TROUBLESHOOTING.md).

## 3. Dein erster Auftrag ohne Codex

In der Übung prüfst du, **ob eine neu hinzugefügte Notiz in der Liste erscheint**.

### A. Den Fehler entdecken

1. Bleib oben im Bereich **Büro**. Wähle im Projektmenü **Lumen Notes** und klicke **Neuer Auftrag**.
2. Lass den vorausgefüllten Auftrag stehen. Wähle unter **Betriebsmodus** die Option **Manuell · festgelegten Browserlauf starten** und klicke **Auftrag starten**.
3. Klicke Benjamin an und öffne im Command Center den Tab **Browser**. Du siehst echte Bilder aus dem Testbrowser. Benjamin öffnet die Notizseite, gibt einen Übungstext ein und klickt auf **Add note**.
4. Öffne oben **Aufträge & Tests** und wähle deinen Auftrag im **Verlauf**. Warte gegebenenfalls auf **Zuweisung offen**. Unter **Testergebnisse** sollten **Erstprüfung** und **Reproduktion** fehlgeschlagen sein. Die Notiz ist in beiden Browserläufen ausgeblieben. Genau diesen vorbereiteten Fehler sollst du bei der Übung sehen.

### B. Die Korrektur prüfen und freigeben

1. Klicke in **Aufträge & Tests** auf **Leo zuweisen**.
2. Warte auf **Änderungsfreigabe offen** und lies den **Korrekturvorschlag**. Du siehst die alte und die vorgeschlagene Zeile. Kurz gesagt soll der Knopf das Formular absenden, damit die Notiz in der Liste landet.
3. Klicke **Korrektur freigeben**. AI Office übernimmt die Änderung in die Kopie für diesen Auftrag. Danach startet Benjamin einen frischen Browserlauf und wiederholt den Test.
4. Warte auf **Abgeschlossen**. Unter **Testergebnisse** sollten weiterhin die zwei fehlgeschlagenen Prüfungen und zusätzlich ein **bestandener Wiederholungstest** stehen. So kannst du den Unterschied vor und nach der Korrektur erkennen.

### C. Das Ergebnis sichern

- Öffne beim **Wiederholungstest** den **Screenshot**. Die Übungsnotiz sollte unter **All notes** sichtbar sein.
- Klicke **Bericht laden**, um eine Textdatei im Markdown-Format herunterzuladen. Sie enthält Auftrag, Fehler, Änderung und Prüfergebnisse. Markdown kannst du in einem Texteditor lesen. Für die Links auf die Nachweise muss AI Office laufen und deine angemeldete Sitzung verfügbar sein.
- Wenn du wissen willst, was am Rechner ausgeführt wurde, öffne **Büro**, wähle **Leo** und dann **Terminal**. `Exit 0` bedeutet hier, dass die Syntaxprüfung des JavaScript-Programms erfolgreich war. Ob die Notiz tatsächlich erscheint, zeigt der Wiederholungstest.

Ein **Trace** ist eine ausführlichere Playwright-Aufzeichnung mit den Testschritten und Browserzuständen. Für die erste Übung reichen die Screenshots und der Bericht.

## 4. Dieselbe Übung mit Codex

Wenn unten im Command Center **ChatGPT-Anmeldung erkannt** steht, kannst du einen zweiten Auftrag in **Lumen Notes** anlegen. Der neue Auftrag bekommt wieder eine unveränderte Übungskopie und zeigt den ursprünglichen Fehler erneut.

1. Wähle in **Neuer Auftrag** die Option **Assistiert · Codex plant, du gibst frei**. Beim Start erhält Codex deinen Auftragstext und das erwartete Ergebnis. Verwende für die Übung den vorausgefüllten Text.
2. Öffne **Aufträge & Tests**. Sobald **Planfreigabe offen** erscheint, lies den **Codex-Arbeitsplan** und klicke **Plan freigeben**. Benjamin startet dann die Browserprüfungen.
3. Wenn der Fehler bestätigt ist, klicke **Leo zuweisen und Ausschnitt senden**, sofern du der Übermittlung zustimmst. Diese Aktion sendet den HTML-Knopf und den JavaScript-Formularhandler der synthetischen Lumen-Seite an Codex. Der Vorschlag erscheint anschließend im Auftrag.
4. Prüfe den Vorschlag. **Korrektur freigeben** wendet ihn in der Übungskopie an und startet den Wiederholungstest wie im manuellen Ablauf.

| Was du verstehen willst | Wo du nachsiehst |
| --- | --- |
| Arbeitet Orion oder Leo gerade? | Klick im **Büro** auf die Figur und wähle **Live**. Dort stehen tatsächlich eingegangene Meldungen. |
| Wartet der Auftrag auf mich? | Unter **Aufträge & Tests** steht, ob Plan, Zuweisung oder Korrektur freigegeben werden müssen. |
| Was passiert im Browser? | Bei **Benjamin** unter **Browser** siehst du die zuletzt aufgenommenen Bilder. |
| Wieso ist ein Schritt blockiert? | Öffne den Auftrag. Er zeigt die Fehlermeldung. Bei einem Codex-Problem kannst du für die Übung einen manuellen Auftrag starten. |

## 5. Ein erstes Projekt für deinen Arbeitsalltag

Mit Lumen Notes hast du den ganzen Ablauf kennengelernt. Bei einer **selbst verbundenen Seite** prüft die aktuelle Version, ob sie erreichbar ist und eine festgelegte Überschrift im Browser sichtbar ist. Das ist zum Beispiel brauchbar, wenn du nach einer Änderung bestätigen willst, dass dein Team in einer lokalen Vorschau die richtige Seite erreicht.

| Situation | Ein kleiner, sinnvoller Test |
| --- | --- |
| Eine Angebotsseite wurde überarbeitet. | Öffne die lokale Vorschau der Angebotsseite und prüfe die sichtbare Überschrift **Angebote für Unternehmen**. |
| Ein Kollege hat einen Seitenpfad angepasst. | Prüfe den vorgesehenen lokalen Menü-Zielpfad und die erwartete Überschrift **Unsere Leistungen**. |
| Du willst eine Änderung intern abnehmen. | Lege ein Prüfkriterium fest, führe den Lauf aus und nenne das Ergebnis im Übergabegespräch. Der Bericht hält fest, was tatsächlich geprüft wurde. |

### Ein konkretes Beispiel

1. Öffne die **bereits laufende lokale Testseite** in deinem Browser. Eine Beispieladresse wäre `http://127.0.0.1:43100/angebote`. Verwende die tatsächliche Adresse deiner Testseite.
2. Schreibe die sichtbare Überschrift mit genau der Schreibweise auf der Seite ab, zum Beispiel `Angebote für Unternehmen`.
3. Öffne in AI Office **Projekte → Projekt verbinden**. Gib einen leicht verständlichen Namen, deine tatsächliche **Lokale Testadresse** und die **Erwartete sichtbare Überschrift** ein. Bestätige, dass du diese Testinstanz prüfen darfst und synthetische Daten verwendest.
4. Klicke **Projekt verbinden**, dann **Im Büro öffnen**. Starte dort einen manuellen Auftrag. Du kannst diese Beschreibung als Vorlage für das Feld **Auftrag** verwenden.

   > Prüfe die lokale Angebotsseite nach der letzten Textänderung. Die Überschrift „Angebote für Unternehmen“ soll im Browser sichtbar sein.

5. Öffne **Aufträge & Tests** und lies den Befund. Du kannst das Ergebnis und einen Screenshot als kleinen internen Abnahmenachweis nutzen.

Eine **lokale Testseite** ist eine Vorschau, die auf deinem eigenen Rechner läuft. Für AI Office beginnt ihre Adresse mit `http://127.0.0.1:`. Die Zahl nach dem Doppelpunkt ist der Port. Verwende den Port deiner Testseite ab 1024 und eine direkte Adresse ohne Anmeldedaten oder Zusätze nach einem Fragezeichen. Wenn deine Website bisher nur unter einer öffentlichen Internetadresse erreichbar ist, kannst du zunächst mit Lumen Notes üben.

Der Auftragstext beschreibt dein Ziel. Welche Aktion tatsächlich geprüft wird, legt das Projekt fest. Bei einer verbundenen Seite bleibt der Test auf die Überschrift begrenzt. Der Versand eines Kontaktformulars braucht einen eigenen Funktionstest. Der Korrekturablauf steht in dieser Version für das mitgelieferte Übungsprojekt zur Verfügung. Weitere Arbeitsabläufe findest du als geplante Funktionen in der [Roadmap](ROADMAP.md).

## 6. Pausieren, stoppen und später weitermachen

- **Auftrag abbrechen** beendet den ausgewählten laufenden oder auf Freigabe wartenden Auftrag. Die bisherigen Ereignisse bleiben im Verlauf.
- **Not-Aus → Jetzt stoppen** unterbricht einen aktiven Lauf und sperrt neue Starts. Mit **Betrieb freigeben** hebst du die Sperre auf. Für einen abgebrochenen Auftrag legst du einen neuen Lauf an.
- **Strg+C** in PowerShell beendet die ganze Anwendung. Wenn du sie später erneut startest und den neuen Startlink öffnest, bleiben deine bisherigen Projekte und Berichte erhalten.

Zum Einstieg kannst du die manuelle Lumen-Übung durchspielen und den Screenshot des bestandenen Wiederholungstests öffnen. Danach kannst du denselben Ablauf assistiert ausprobieren oder eine lokale Seite aus deinem Arbeitsalltag für eine erste konkrete Prüfung verbinden.
