# Airmius-Webabnahme nach dem PDF-Prüfkatalog

Start am 12. Dezember 2026 im lokalen Arbeitsbaum auf Basis von `fd3aa1548`. Geprüft wird das Web mit synthetischen Konten und isoliertem SQLite. Die [Prüfmatrix](airmius-web-pruefmatrix.csv) enthält alle 490 Fall-IDs aus 48 Kapiteln, PDF-Seite, Prüfschritte, Erwartung, Zuständigkeit und den aktuellen Nachweis. Die Spalte **Referenzstatus PDF** enthält die Markierungen aus dem Original. Der aktuelle Stand steht in **Web-Status**.

**Stand der Einzelabnahme** · 7 bestanden, 50 teilbelegt, 432 offen und 1 blockiert.

## Erste Welle im AI Office

Salvatore koordinierte vier vorhandene lokale Prüfprofile. Benjamin prüfte Web-Einstieg und Vereinskontext, Ethan Teamrollenangebote, Charlotte den freigegebenen Trainingsbericht, Amelia die offene Partnerschaftsanfrage. Alle 21 Einzelausführungen in Chromium auf Desktop, Tablet und Smartphone bestanden. AI Office weist weiterhin offene PDF-Abnahmepunkte aus. [Auftragsbericht](http://localhost:43031/api/runs/f85fa705-5c26-452c-a2b4-7f61703eee21/report)

Nach der lokalen Aktualisierung waren die sechs Prüfprofile im bestehenden Büro auswählbar. Amelias neues Prüfprofil für T48-01 endete mit **Prüfprofil bestanden**. Der Bericht weist den Serverumfang und die Browsergrenze des Profils aus. [Amelias Nachprüfung](http://localhost:43031/api/runs/31ef612a-4670-456c-8df8-02bc8063d315/report)

Charlottes Büroauftrag zu T37-10 bestätigte nach der Korrektur des Profilfilters **3 von 3** Browserprüfungen. [Charlottes Nachprüfung](http://localhost:43031/api/runs/41ef4b60-9fc2-4720-a3b1-34c6f4e9aba6/report)

## Vorrangige Fälle aus dem PDF

| Fall | Webablauf | Verantwortlich | Nachweis |
| --- | --- | --- | --- |
| T01-05 | Anmeldung und richtiger Arbeitsbereich für fünf Testkonten | Benjamin | 15 Browserausführungen bestanden |
| T03-08 | Suche ohne Treffer, Sonderzeichen, Eingabelimit und kontrollierte Anfragen | Benjamin | 3 Browserausführungen bestanden |
| T37-01 | Registrierung und Bestätigung bis zur Aufnahme in Verein und Team und zum Training | Ilias | 3 Browserausführungen bestanden, mit lokal signiertem Bestätigungslink |
| T37-10 | Trainingsplan, Protokoll, Trainerfeedback und Wochenübersicht | Charlotte | 3 Browserausführungen bestanden |
| T48-01 | Aufnahme, Beitragsrechnung über 80 €, Teilzahlung über 10 € und 70 € Restbetrag | Amelia | Webserverprüfung und getrennte Browser-Sitzungen bestanden |
| T48-02 | Beitrag melden, moderieren, als Autor Einspruch erheben und die Entscheidung erhalten | Benjamin | 3 Browserausführungen bestanden |
| T48-03 | Zwei Kinder verwalten, Terminantwort trennen und Zugriff auf ein Kind entziehen | Ilias | 3 Browserausführungen mit je zwei getrennten Sitzungen bestanden |

Für T48-01 beschreibt PDF-Seite 77 den Beitragsnachweis mit den Beträgen und dem Gerätewechsel. Die Kurzfassung auf Seite 3 nennt den Fall „Beitrag“.

**Abnahme im Web:** Ein Fall gilt als **Bestanden**, wenn die Schritte und Erwartungen für seinen Webumfang mit aktuellen Nachweisen erfüllt sind. **Teilbelegt** steht für einen konkret geprüften Ausschnitt. Bei **Blockiert** hält die Matrix fest, welche Voraussetzung fehlt. Bei offenen Fällen weist die Zuständigkeit aus, wer die Prüffälle übernimmt. Native Abläufe und echte externe Zustellungen werden nur in einer dafür vorgesehenen Testumgebung geprüft.

## Arbeitsprotokoll

- Die erste Bestandsaufnahme führte vorhandene Profile und die im PDF referenzierten Laravel- und aktuellen Frontend-Tests aus. Ein Eintrag in einer Testsammlung bedeutet nur dann eine Einzelabnahme, wenn die ausgeführten Assertions dem konkreten Fall zugeordnet sind.
- Bestätigte Fehler erhalten einen reproduzierbaren Test, eine lokale Korrektur und einen erneuten Test. Ergebnisse und offene Schritte stehen unter der Fall-ID. [Testprotokoll](../TEST_RESULTS.md) · [Fehlerliste](../KNOWN_BUGS.md)
